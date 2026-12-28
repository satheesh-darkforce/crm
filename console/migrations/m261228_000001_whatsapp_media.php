<?php

use yii\db\Migration;

/**
 * Files on WhatsApp messages (photos, PDFs, voice notes, videos) — received and sent.
 *
 *  - media_id:   WhatsApp's id for the file (received files can be fetched for 7 days)
 *  - media_mime / media_name / media_size: what the file is
 *  - media_path: where the CRM keeps its own copy, under backend/runtime/whatsapp-media/
 *
 * Columns are added last (MariaDB adds them in place, no table rebuild) and only when missing.
 */
class m261228_000001_whatsapp_media extends Migration
{
    private const COLUMNS = ['media_id', 'media_mime', 'media_name', 'media_size', 'media_path'];

    public function safeUp()
    {
        $table = $this->db->getTableSchema('{{%whatsapp_message}}', true);
        $add = [
            'media_id'   => $this->string(128)->null()->comment('WhatsApp media id'),
            'media_mime' => $this->string(100)->null(),
            'media_name' => $this->string(255)->null()->comment('Original file name'),
            'media_size' => $this->integer()->null()->comment('Bytes'),
            'media_path' => $this->string(255)->null()->comment('CRM copy, relative to runtime/whatsapp-media'),
        ];
        foreach ($add as $name => $type) {
            if (!isset($table->columns[$name])) {
                $this->addColumn('{{%whatsapp_message}}', $name, $type);
            }
        }
    }

    public function safeDown()
    {
        $table = $this->db->getTableSchema('{{%whatsapp_message}}', true);
        foreach (array_reverse(self::COLUMNS) as $name) {
            if (isset($table->columns[$name])) {
                $this->dropColumn('{{%whatsapp_message}}', $name);
            }
        }
    }
}
