<?php

namespace brightlabs\craftsalesforce\services;

use Craft;
use craft\db\Query;
use craft\helpers\DateTimeHelper;
use craft\helpers\Db;
use craft\helpers\StringHelper;
use DateInterval;
use DateTime;
use DateTimeZone;
use Throwable;
use yii\base\Component;

/**
 * Records public assignment searches and reads them back for the CP.
 *
 * No visitor data is stored. The visitor's IP and user agent are only used
 * inside a short-lived hashed cache key to skip repeat requests.
 */
class SearchHistory extends Component
{
    public const TABLE_SEARCHES = '{{%salesforce_assignment_searches}}';
    public const TABLE_TERMS = '{{%salesforce_assignment_search_terms}}';

    public const RETENTION_DAYS = 30;

    /** Seconds an identical search from the same visitor is ignored for. */
    public const DEDUPE_SECONDS = 300;

    public const KIND_KEYWORD = 'keyword';
    public const KIND_TYPE = 'type';
    public const KIND_SECTOR = 'sector';
    public const KIND_COUNTRY = 'country';

    public const KINDS = [
        self::KIND_KEYWORD,
        self::KIND_TYPE,
        self::KIND_SECTOR,
        self::KIND_COUNTRY,
    ];

    /**
     * Logs a search made through the public assignments listing.
     *
     * Pagination requests, empty searches and repeats from the same visitor
     * within DEDUPE_SECONDS are skipped. Sort order is ignored. Errors are
     * logged and never thrown, so search keeps working if logging fails.
     */
    public function logSearch(
        ?string $keyword,
        ?string $types,
        ?string $sectors,
        ?string $countries,
        int $page,
        int $resultCount
    ): void {
        try {
            if ($page > 0) {
                return;
            }

            $keyword = $this->normaliseKeyword($keyword);
            $filters = [
                self::KIND_TYPE => $this->splitFilter($types),
                self::KIND_SECTOR => $this->splitFilter($sectors),
                self::KIND_COUNTRY => $this->splitFilter($countries),
            ];

            if ($keyword === null && !array_filter($filters)) {
                return;
            }

            if (!$this->claimDedupeSlot($keyword, $filters)) {
                return;
            }

            $this->insertSearch($keyword, $filters, $resultCount);
        } catch (Throwable $e) {
            Craft::error('Could not log assignment search: ' . $e->getMessage(), 'salesforce');
        }
    }

    /**
     * Returns one page of searches in the range, newest first.
     *
     * @return array{rows: array, total: int}
     */
    public function getSearches(DateTime $from, DateTime $to, int $page = 1, int $limit = 50): array
    {
        $query = (new Query())
            ->from(self::TABLE_SEARCHES)
            ->where(['>=', 'dateCreated', Db::prepareDateForDb($from)])
            ->andWhere(['<', 'dateCreated', Db::prepareDateForDb($to)]);

        $total = (int) $query->count();

        $rows = $query
            ->select(['id', 'keyword', 'types', 'sectors', 'countries', 'resultCount', 'dateCreated'])
            ->orderBy(['dateCreated' => SORT_DESC, 'id' => SORT_DESC])
            ->offset(max(0, $page - 1) * $limit)
            ->limit($limit)
            ->all();

        foreach ($rows as &$row) {
            $row['dateCreated'] = DateTimeHelper::toDateTime($row['dateCreated']);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Returns the most searched values for each kind in the range.
     *
     * @return array<string, array<int, array{value: string, total: int}>>
     */
    public function getTopTerms(DateTime $from, DateTime $to, int $limit = 10): array
    {
        $top = [];

        foreach (self::KINDS as $kind) {
            $top[$kind] = (new Query())
                ->select(['value', 'total' => 'COUNT(*)'])
                ->from(self::TABLE_TERMS)
                ->where(['kind' => $kind])
                ->andWhere(['>=', 'dateCreated', Db::prepareDateForDb($from)])
                ->andWhere(['<', 'dateCreated', Db::prepareDateForDb($to)])
                ->groupBy(['value'])
                ->orderBy(['total' => SORT_DESC, 'value' => SORT_ASC])
                ->limit($limit)
                ->all();
        }

        return $top;
    }

    /**
     * Deletes searches older than the retention period. Their terms are
     * removed by the foreign key cascade.
     */
    public function purgeExpired(): int
    {
        return Db::delete(self::TABLE_SEARCHES, [
            '<', 'dateCreated', Db::prepareDateForDb($this->getRetentionStart()),
        ]);
    }

    /**
     * Works out the date range to show from the CP filter values.
     *
     * Defaults to the full retention period. The start is never earlier than
     * the retention period allows. Dates are whole days in the site timezone.
     *
     * @param mixed $from Raw `from` query param (date string or Craft date field array)
     * @param mixed $to Raw `to` query param
     * @return array{from: DateTime, to: DateTime, toExclusive: DateTime}
     */
    public function resolveRange(mixed $from, mixed $to): array
    {
        $timezone = new DateTimeZone(Craft::$app->getTimeZone());
        $today = new DateTime('today', $timezone);
        $earliest = (clone $today)->sub(new DateInterval('P' . self::RETENTION_DAYS . 'D'));

        $fromDate = $this->toLocalDay($from, $timezone) ?? $earliest;
        $toDate = $this->toLocalDay($to, $timezone) ?? $today;

        if ($fromDate < $earliest) {
            $fromDate = $earliest;
        }

        if ($toDate > $today) {
            $toDate = $today;
        }

        if ($toDate < $fromDate) {
            $toDate = clone $fromDate;
        }

        return [
            'from' => $fromDate,
            'to' => $toDate,
            'toExclusive' => (clone $toDate)->add(new DateInterval('P1D')),
        ];
    }

    public function getRetentionStart(): DateTime
    {
        return (new DateTime('now', new DateTimeZone('UTC')))
            ->sub(new DateInterval('P' . self::RETENTION_DAYS . 'D'));
    }

    private function normaliseKeyword(?string $keyword): ?string
    {
        $keyword = trim(preg_replace('/\s+/u', ' ', (string) $keyword));

        if ($keyword === '') {
            return null;
        }

        return mb_substr($keyword, 0, 255);
    }

    /**
     * @return string[]
     */
    private function splitFilter(?string $value): array
    {
        $values = array_map(
            fn(string $item) => mb_substr(trim($item), 0, 255),
            explode(';', (string) $value)
        );
        $values = array_values(array_unique(array_filter($values, fn(string $item) => $item !== '')));
        sort($values, SORT_NATURAL | SORT_FLAG_CASE);

        return $values;
    }

    /**
     * Returns true the first time a visitor makes this search within the
     * dedupe window, false for repeats.
     */
    private function claimDedupeSlot(?string $keyword, array $filters): bool
    {
        $request = Craft::$app->getRequest();

        $key = 'salesforce-search-history:' . md5(implode('|', [
            (string) $request->getUserIP(),
            (string) $request->getUserAgent(),
            mb_strtolower((string) $keyword),
            json_encode($filters),
        ]));

        return Craft::$app->getCache()->add($key, 1, self::DEDUPE_SECONDS);
    }

    private function insertSearch(?string $keyword, array $filters, int $resultCount): void
    {
        $db = Craft::$app->getDb();
        $now = Db::prepareDateForDb(new DateTime());

        $transaction = $db->beginTransaction();

        try {
            $db->createCommand()->insert(self::TABLE_SEARCHES, [
                'keyword' => $keyword,
                'types' => $this->joinFilter($filters[self::KIND_TYPE]),
                'sectors' => $this->joinFilter($filters[self::KIND_SECTOR]),
                'countries' => $this->joinFilter($filters[self::KIND_COUNTRY]),
                'resultCount' => $resultCount,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => StringHelper::UUID(),
            ])->execute();

            $searchId = (int) $db->getLastInsertID();

            $terms = [];

            if ($keyword !== null) {
                $terms[] = [$searchId, self::KIND_KEYWORD, mb_strtolower($keyword), $now];
            }

            foreach ($filters as $kind => $values) {
                foreach ($values as $value) {
                    $terms[] = [$searchId, $kind, $value, $now];
                }
            }

            if ($terms) {
                $db->createCommand()->batchInsert(
                    self::TABLE_TERMS,
                    ['searchId', 'kind', 'value', 'dateCreated'],
                    $terms
                )->execute();
            }

            $transaction->commit();
        } catch (Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    private function joinFilter(array $values): ?string
    {
        return $values ? implode(';', $values) : null;
    }

    private function toLocalDay(mixed $value, DateTimeZone $timezone): ?DateTime
    {
        if (empty($value) || (is_array($value) && empty($value['date']))) {
            return null;
        }

        try {
            $date = DateTimeHelper::toDateTime($value, true);
        } catch (Throwable) {
            return null;
        }

        if (!$date) {
            return null;
        }

        return new DateTime($date->format('Y-m-d'), $timezone);
    }
}
