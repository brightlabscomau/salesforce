<?php

namespace brightlabs\craftsalesforce\migrations;

use brightlabs\craftsalesforce\services\SearchHistory;
use craft\db\Migration;

/**
 * Creates the tables that store public assignment searches.
 */
class m261201_000000_create_search_history_tables extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(SearchHistory::TABLE_SEARCHES)) {
            $this->createTable(SearchHistory::TABLE_SEARCHES, [
                'id' => $this->primaryKey(),
                'keyword' => $this->string(255)->null(),
                'types' => $this->text()->null(),
                'sectors' => $this->text()->null(),
                'countries' => $this->text()->null(),
                'resultCount' => $this->integer()->notNull()->defaultValue(0),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);

            $this->createIndex(null, SearchHistory::TABLE_SEARCHES, ['dateCreated']);
        }

        if (!$this->db->tableExists(SearchHistory::TABLE_TERMS)) {
            $this->createTable(SearchHistory::TABLE_TERMS, [
                'id' => $this->primaryKey(),
                'searchId' => $this->integer()->notNull(),
                'kind' => $this->string(20)->notNull(),
                'value' => $this->string(255)->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
            ]);

            $this->createIndex(null, SearchHistory::TABLE_TERMS, ['kind', 'value', 'dateCreated']);
            $this->createIndex(null, SearchHistory::TABLE_TERMS, ['dateCreated']);

            $this->addForeignKey(
                null,
                SearchHistory::TABLE_TERMS,
                'searchId',
                SearchHistory::TABLE_SEARCHES,
                'id',
                'CASCADE',
                null
            );
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(SearchHistory::TABLE_TERMS);
        $this->dropTableIfExists(SearchHistory::TABLE_SEARCHES);

        return true;
    }
}
