<?php

use yii\db\Migration;

/**
 * Links the sales chain by id: lead.client_id (the client a lead became) and
 * client_quotation.lead_id (the lead a quotation was made for).
 *
 * Backfill: converted leads are matched to a client by phone (last 10 digits),
 * then by name; quotations get the most recent lead linked to their client.
 * Additive and safe to re-run.
 */
class m261113_000001_link_leads_clients_quotes extends Migration
{
    public function safeUp()
    {
        $leadCols  = $this->db->getTableSchema('{{%lead}}', true)->columnNames;
        $quoteCols = $this->db->getTableSchema('{{%client_quotation}}', true)->columnNames;

        if (!in_array('client_id', $leadCols, true)) {
            $this->addColumn('{{%lead}}', 'client_id', $this->bigInteger()->null()->after('is_client'));
            $this->createIndex('idx-lead-client_id', '{{%lead}}', 'client_id');
        }
        if (!in_array('lead_id', $quoteCols, true)) {
            $this->addColumn('{{%client_quotation}}', 'lead_id', $this->bigInteger()->null()->after('client_id'));
            $this->createIndex('idx-client_quotation-lead_id', '{{%client_quotation}}', 'lead_id');
        }

        // Leads already turned into clients: match on phone, then on name.
        $this->execute("
            UPDATE {{%lead}} l
            JOIN {{%client}} c ON c.status = 1 AND c.phone <> '' AND l.contact_no <> ''
                AND RIGHT(REGEXP_REPLACE(c.phone, '[^0-9]', ''), 10) = RIGHT(REGEXP_REPLACE(l.contact_no, '[^0-9]', ''), 10)
            SET l.client_id = c.id, l.is_client = 1
            WHERE l.client_id IS NULL AND (l.is_client = 1 OR l.lead_status = 5)");
        $this->execute("
            UPDATE {{%lead}} l
            JOIN {{%client}} c ON c.status = 1 AND (c.client_name = l.client_name OR c.company_name = l.client_name)
            SET l.client_id = c.id
            WHERE l.client_id IS NULL AND l.is_client = 1");
        // Quotations: the latest lead of the same client.
        $this->execute("
            UPDATE {{%client_quotation}} q
            JOIN (SELECT client_id, MAX(id) AS lead_id FROM {{%lead}} WHERE client_id IS NOT NULL AND status <> 0 GROUP BY client_id) l
              ON l.client_id = q.client_id
            SET q.lead_id = l.lead_id
            WHERE q.lead_id IS NULL");
    }

    public function safeDown()
    {
        $this->dropIndex('idx-client_quotation-lead_id', '{{%client_quotation}}');
        $this->dropColumn('{{%client_quotation}}', 'lead_id');
        $this->dropIndex('idx-lead-client_id', '{{%lead}}');
        $this->dropColumn('{{%lead}}', 'client_id');
    }
}
