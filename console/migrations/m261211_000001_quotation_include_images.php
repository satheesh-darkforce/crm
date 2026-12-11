<?php

use yii\db\Migration;

/**
 * Per-quotation choice: include the product images page in the quotation PDF.
 * Existing quotations keep showing no images page (0).
 */
class m261211_000001_quotation_include_images extends Migration
{
    public function safeUp()
    {
        $table = $this->db->getTableSchema('{{%client_quotation}}', true);
        if (!isset($table->columns['include_images'])) {
            // Added last: MariaDB adds it in place, no table rebuild.
            $this->addColumn('{{%client_quotation}}', 'include_images',
                $this->tinyInteger(1)->notNull()->defaultValue(0)->comment('1 = add the product images page to the PDF'));
        }
    }

    public function safeDown()
    {
        $this->dropColumn('{{%client_quotation}}', 'include_images');
    }
}
