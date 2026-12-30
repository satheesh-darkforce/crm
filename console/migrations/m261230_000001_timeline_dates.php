<?php

use yii\db\Migration;

/**
 * Dates the lead timeline needs that were never stored:
 *
 *  - client.created_at / created_by      when (and by whom) the client record was made
 *  - invoice.converted_at / converted_by when a proforma became a tax invoice
 *                                        (conversion re-uses the same row, so this was lost)
 *
 * Existing clients get created_at backfilled from the earliest date we do know for them
 * (their first quotation, first invoice or the converted date of their lead): the client
 * existed by then. Conversions done before this migration stay unknown (NULL).
 *
 * Columns are added last (MariaDB adds them in place, no table rebuild) and only when missing.
 */
class m261230_000001_timeline_dates extends Migration
{
    public function safeUp()
    {
        $client = $this->db->getTableSchema('{{%client}}', true);
        if (!isset($client->columns['created_at'])) {
            $this->addColumn('{{%client}}', 'created_at', $this->dateTime()->null()->comment('When the client was added'));
        }
        if (!isset($client->columns['created_by'])) {
            $this->addColumn('{{%client}}', 'created_by', $this->integer()->null()->comment('user.user_id who added the client'));
        }

        $invoice = $this->db->getTableSchema('{{%invoice}}', true);
        if (!isset($invoice->columns['converted_at'])) {
            $this->addColumn('{{%invoice}}', 'converted_at', $this->dateTime()->null()->comment('When the proforma was converted to a tax invoice'));
        }
        if (!isset($invoice->columns['converted_by'])) {
            $this->addColumn('{{%invoice}}', 'converted_by', $this->integer()->null()->comment('user.user_id who converted it'));
        }

        // Backfill: the earliest known activity of each client.
        $this->execute(<<<'SQL'
UPDATE {{%client}} c
LEFT JOIN (SELECT client_id, MIN(created_at) d FROM {{%client_quotation}} WHERE created_at IS NOT NULL GROUP BY client_id) q ON q.client_id = c.id
LEFT JOIN (SELECT client_id, MIN(created_date) d FROM {{%invoice}} WHERE created_date IS NOT NULL GROUP BY client_id) i ON i.client_id = c.id
LEFT JOIN (SELECT client_id, MIN(converted_date_time) d FROM {{%lead}} WHERE client_id > 0 AND converted_date_time IS NOT NULL GROUP BY client_id) l ON l.client_id = c.id
SET c.created_at = LEAST(COALESCE(q.d, '9999-12-31'), COALESCE(i.d, '9999-12-31'), COALESCE(l.d, '9999-12-31'))
WHERE c.created_at IS NULL AND (q.d IS NOT NULL OR i.d IS NOT NULL OR l.d IS NOT NULL)
SQL);
    }

    public function safeDown()
    {
        $this->dropColumn('{{%invoice}}', 'converted_by');
        $this->dropColumn('{{%invoice}}', 'converted_at');
        $this->dropColumn('{{%client}}', 'created_by');
        $this->dropColumn('{{%client}}', 'created_at');
    }
}
