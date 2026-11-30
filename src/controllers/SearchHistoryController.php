<?php

namespace brightlabs\craftsalesforce\controllers;

use brightlabs\craftsalesforce\Salesforce;
use brightlabs\craftsalesforce\services\SearchHistory;
use craft\web\Controller;
use craft\web\View;
use yii\web\Response;

/**
 * CP screen listing public assignment searches.
 */
class SearchHistoryController extends Controller
{
    public const PERMISSION = 'salesforce-viewSearchHistory';

    private const PAGE_SIZE = 50;

    public function actionIndex(): Response
    {
        $this->requireCpRequest();
        $this->requirePermission(self::PERMISSION);

        $service = Salesforce::getInstance()->searchHistory;

        $range = $service->resolveRange(
            $this->request->getQueryParam('from'),
            $this->request->getQueryParam('to')
        );

        $page = max(1, (int) $this->request->getQueryParam('page', 1));
        $searches = $service->getSearches($range['from'], $range['toExclusive'], $page, self::PAGE_SIZE);
        $totalPages = max(1, (int) ceil($searches['total'] / self::PAGE_SIZE));

        // An out-of-range page (e.g. after narrowing the dates) shows the last page
        if ($page > $totalPages) {
            $page = $totalPages;
            $searches = $service->getSearches($range['from'], $range['toExclusive'], $page, self::PAGE_SIZE);
        }

        return $this->renderTemplate('salesforce/search-history/_index', [
            'from' => $range['from'],
            'to' => $range['to'],
            'searches' => $searches['rows'],
            'total' => $searches['total'],
            'page' => $page,
            'totalPages' => $totalPages,
            'topTerms' => $service->getTopTerms($range['from'], $range['toExclusive']),
            'retentionDays' => SearchHistory::RETENTION_DAYS,
        ], View::TEMPLATE_MODE_CP);
    }
}
