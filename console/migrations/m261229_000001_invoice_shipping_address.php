<?php

use yii\db\Migration;

/**
 * Shipping address on tax invoices and proformas, as on quotations (m261228_000002).
 *
 *  - ship_same_as_billing: 1 = ship to the billing address (the client's), 0 = ship to shipping_address
 *  - shipping_name:        consignee printed above the shipping address (blank = the billing name)
 *  - shipping_address:     the site / delivery address when it is not the billing address
 *
 * The PDF printed SHIP TO from the linked quotation until now. Invoices made from a quote
 * that ships elsewhere take that quote's shipping address, so their PDFs do not change.
 *
 * Columns are added last (MariaDB adds them in place, no table rebuild) and only when missing.
 */
class m261229_000001_invoice_shipping_address extends Migration
{
    public function safeUp()
    {
        $table = $this->db->getTableSchema('{{%invoice}}', true);
        if (!isset($table->columns['ship_same_as_billing'])) {
            $this->addColumn('{{%invoice}}', 'ship_same_as_billing',
                $this->tinyInteger(1)->notNull()->defaultValue(1)->comment('1 = ship to the billing address'));
        }
        if (!isset($table->columns['shipping_name'])) {
            $this->addColumn('{{%invoice}}', 'shipping_name',
                $this->string(255)->null()->comment('Consignee; blank = the billing name'));
        }
        if (!isset($table->columns['shipping_address'])) {
            $this->addColumn('{{%invoice}}', 'shipping_address',
                $this->string(1000)->null()->comment('Used when ship_same_as_billing = 0'));
        }

        $quotes = $this->db->getTableSchema('{{%client_quotation}}', true);
        if ($quotes && isset($quotes->columns['shipping_address'])) {
            $this->execute("UPDATE {{%invoice}} i JOIN {{%client_quotation}} q ON q.id = i.quotation_id
                SET i.ship_same_as_billing = 0, i.shipping_address = q.shipping_address
                WHERE q.ship_same_as_billing = 0 AND q.shipping_address IS NOT NULL AND q.shipping_address <> ''
                  AND (i.shipping_address IS NULL OR i.shipping_address = '')");
        }
    }

    public function safeDown()
    {
        $table = $this->db->getTableSchema('{{%invoice}}', true);
        if (isset($table->columns['shipping_address'])) {
            $this->dropColumn('{{%invoice}}', 'shipping_address');
        }
        if (isset($table->columns['shipping_name'])) {
            $this->dropColumn('{{%invoice}}', 'shipping_name');
        }
        if (isset($table->columns['ship_same_as_billing'])) {
            $this->dropColumn('{{%invoice}}', 'ship_same_as_billing');
        }
    }
}
