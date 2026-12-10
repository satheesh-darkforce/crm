<?php

use yii\db\Migration;

/**
 * WhatsApp chat history (WhatsApp Business Cloud API): every message sent from
 * the CRM and every reply received through the webhook, linked to a lead by phone.
 */
class m261201_000002_whatsapp_message extends Migration
{
    public function safeUp()
    {
        if ($this->db->getTableSchema('{{%whatsapp_message}}', true) !== null) {
            return;
        }
        $this->createTable('{{%whatsapp_message}}', [
            'id'         => $this->primaryKey(),
            'lead_id'    => $this->integer()->null(),
            'phone'      => $this->string(20)->notNull()->comment('Client number, digits with country code (919876543210)'),
            'direction'  => $this->tinyInteger()->notNull()->comment('1 = received from client, 2 = sent from CRM'),
            'msg_type'   => $this->string(20)->notNull()->defaultValue('text'),
            'body'       => $this->text()->null(),
            'template'   => $this->string(120)->null(),
            'wa_id'      => $this->string(128)->null()->comment('WhatsApp message id (wamid…)'),
            'status'     => $this->string(20)->notNull()->defaultValue('sent')->comment('sent | delivered | read | failed | received'),
            'error'      => $this->text()->null(),
            'is_read'    => $this->tinyInteger()->notNull()->defaultValue(0)->comment('Received message opened in the CRM'),
            'created_by' => $this->bigInteger()->null(),
            'created_at' => $this->dateTime()->notNull(),
            'status_at'  => $this->dateTime()->null(),
        ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        $this->createIndex('idx-wa-phone', '{{%whatsapp_message}}', ['phone', 'id']);
        $this->createIndex('idx-wa-lead', '{{%whatsapp_message}}', 'lead_id');
        $this->createIndex('idx-wa-wamid', '{{%whatsapp_message}}', 'wa_id');
        $this->createIndex('idx-wa-unread', '{{%whatsapp_message}}', ['direction', 'is_read']);
    }

    public function safeDown()
    {
        $this->dropTable('{{%whatsapp_message}}');
    }
}
