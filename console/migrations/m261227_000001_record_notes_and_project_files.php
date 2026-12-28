<?php

use yii\db\Migration;

/**
 * Lead / project workspace (view pages modelled on the old Green Divine admin panel):
 *
 *  - record_note        quick notes timeline on a lead or a project (entity = 'lead' | 'project')
 *  - project_attachment files uploaded on the project view (Attachments tab)
 *
 * Both are new tables, so nothing existing is rebuilt. Rows are soft-deleted (status = 0).
 */
class m261227_000001_record_notes_and_project_files extends Migration
{
    public function safeUp()
    {
        $opts = $this->db->driverName === 'mysql'
            ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB'
            : null;

        if ($this->db->getTableSchema('{{%record_note}}', true) === null) {
            $this->createTable('{{%record_note}}', [
                'id'           => $this->bigPrimaryKey(),
                'entity'       => $this->string(20)->notNull()->comment('lead | project'),
                'entity_id'    => $this->bigInteger()->notNull(),
                'note'         => $this->text()->notNull(),
                'created_by'   => $this->bigInteger()->null(),
                'created_date' => $this->dateTime()->notNull(),
                'updated_date' => $this->dateTime()->null(),
                'status'       => $this->tinyInteger(1)->notNull()->defaultValue(1),
            ], $opts);
            $this->createIndex('idx_record_note_entity', '{{%record_note}}', ['entity', 'entity_id', 'status']);
        }

        if ($this->db->getTableSchema('{{%project_attachment}}', true) === null) {
            $this->createTable('{{%project_attachment}}', [
                'id'              => $this->bigPrimaryKey(),
                'project_id'      => $this->bigInteger()->notNull(),
                'attachment_path' => $this->string(255)->notNull(),
                'file_name'       => $this->string(255)->null()->comment('original name shown to users'),
                'type'            => $this->string(20)->null()->comment('file extension'),
                'created_by'      => $this->bigInteger()->null(),
                'created_date'    => $this->dateTime()->notNull(),
                'status'          => $this->tinyInteger(1)->notNull()->defaultValue(1),
            ], $opts);
            $this->createIndex('idx_project_attachment_project', '{{%project_attachment}}', ['project_id', 'status']);
        }
    }

    public function safeDown()
    {
        if ($this->db->getTableSchema('{{%project_attachment}}', true) !== null) {
            $this->dropTable('{{%project_attachment}}');
        }
        if ($this->db->getTableSchema('{{%record_note}}', true) !== null) {
            $this->dropTable('{{%record_note}}');
        }
    }
}
