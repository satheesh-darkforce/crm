<?php

use yii\db\Migration;

/**
 * Mail history: every email the CRM sends (invoice, quotation, reminders, follow-ups),
 * with what was attached. Copies of the attachments are kept under
 * backend/web/uploads/email/<id>/ (git-ignored) so the history shows exactly what went out.
 * Additive; safe to re-run.
 */
class m261201_000001_email_log extends Migration
{
    public function safeUp()
    {
        if ($this->db->getTableSchema('{{%email_log}}', true) !== null) {
            return;
        }
        $this->createTable('{{%email_log}}', [
            'id'           => $this->bigPrimaryKey(),
            'related_type' => $this->string(20)->null()->comment('invoice | quotation | client'),
            'related_id'   => $this->bigInteger()->null(),
            'client_id'    => $this->bigInteger()->null(),
            'purpose'      => $this->string(20)->notNull()->defaultValue('custom')->comment('send | reminder | follow_up | custom'),
            'to_email'     => $this->string(500)->notNull(),
            'cc'           => $this->string(500)->null(),
            'subject'      => $this->string(255)->notNull(),
            'body'         => $this->text()->notNull()->comment('plain text as written; sent as HTML + text'),
            'attachments'  => $this->text()->null()->comment('JSON: [{name, file, size, type}]'),
            'status'       => $this->string(10)->notNull()->defaultValue('sent')->comment('sent | saved (no SMTP: kept on the server) | failed'),
            'error'        => $this->string(500)->null(),
            'sent_by'      => $this->bigInteger()->null(),
            'created_at'   => $this->dateTime()->notNull(),
        ], $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null);
        $this->createIndex('idx_email_related', '{{%email_log}}', ['related_type', 'related_id']);
        $this->createIndex('idx_email_client', '{{%email_log}}', 'client_id');
        $this->createIndex('idx_email_created', '{{%email_log}}', 'created_at');
        $this->addForeignKey('fk_email_client', '{{%email_log}}', 'client_id', '{{%client}}', 'id', 'SET NULL', 'CASCADE');
    }

    public function safeDown()
    {
        $this->dropTable('{{%email_log}}');
    }
}
