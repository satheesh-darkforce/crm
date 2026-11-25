<?php

use yii\db\Migration;

/**
 * Company Settings (Settings → Company Settings): company profile, logo and SMTP
 * details stored as key/value rows. Secrets (the SMTP app password) are stored
 * encrypted. Values here override backend/config/params.php at runtime.
 */
class m261123_000001_app_setting extends Migration
{
    public function safeUp()
    {
        if ($this->db->getTableSchema('{{%app_setting}}', true) !== null) {
            return;
        }
        $this->createTable('{{%app_setting}}', [
            'id'         => $this->primaryKey(),
            'key'        => $this->string(64)->notNull()->unique(),
            'value'      => $this->text()->null(),
            'updated_at' => $this->dateTime()->null(),
            'updated_by' => $this->bigInteger()->null(),
        ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function safeDown()
    {
        $this->dropTable('{{%app_setting}}');
    }
}
