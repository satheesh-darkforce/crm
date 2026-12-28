<?php

use yii\db\Migration;

/**
 * Billing and shipping addresses on quotations.
 *
 *  - address (existing):  the billing address, filled from the client
 *  - ship_same_as_billing: 1 = ship to the billing address, 0 = ship to shipping_address
 *  - shipping_address:     the site / delivery address when it is not the billing address
 *
 * Before this, `address` held the site address and the PDF printed it as SHIP TO when it
 * differed from the client's address. Such quotes are moved over: their old address
 * becomes the shipping address and the client's address becomes the billing address.
 *
 * Columns are added last (MariaDB adds them in place, no table rebuild) and only when missing.
 */
class m261228_000002_quotation_shipping_address extends Migration
{
    public function safeUp()
    {
        $table = $this->db->getTableSchema('{{%client_quotation}}', true);
        if (!isset($table->columns['ship_same_as_billing'])) {
            $this->addColumn('{{%client_quotation}}', 'ship_same_as_billing',
                $this->tinyInteger(1)->notNull()->defaultValue(1)->comment('1 = ship to the billing address'));
        }
        if (!isset($table->columns['shipping_address'])) {
            $this->addColumn('{{%client_quotation}}', 'shipping_address',
                $this->string(1000)->null()->comment('Used when ship_same_as_billing = 0'));
        }

        // Quotes whose address is not the client's address: that address was the site.
        $norm = static function ($s) {
            return strtolower(preg_replace('/[\s,.]+/', '', (string)$s));
        };
        $rows = (new \yii\db\Query())
            ->select(['q.id', 'q.address', 'client_address' => 'c.address'])
            ->from(['q' => '{{%client_quotation}}'])
            ->leftJoin(['c' => '{{%client}}'], 'c.id = q.client_id')
            ->all($this->db);
        foreach ($rows as $r) {
            $site = trim((string)$r['address']);
            $bill = trim((string)$r['client_address']);
            if ($site !== '' && $bill !== '' && $norm($site) !== $norm($bill)) {
                $this->update('{{%client_quotation}}', [
                    'address'              => mb_substr($bill, 0, 500),
                    'ship_same_as_billing' => 0,
                    'shipping_address'     => $site,
                ], ['id' => $r['id']]);
            }
        }
    }

    public function safeDown()
    {
        $table = $this->db->getTableSchema('{{%client_quotation}}', true);
        if (isset($table->columns['shipping_address'])) {
            // Put the site address back where the old code read it.
            $this->execute("UPDATE {{%client_quotation}} SET address = LEFT(shipping_address, 500)
                WHERE ship_same_as_billing = 0 AND shipping_address IS NOT NULL AND shipping_address <> ''");
            $this->dropColumn('{{%client_quotation}}', 'shipping_address');
        }
        if (isset($table->columns['ship_same_as_billing'])) {
            $this->dropColumn('{{%client_quotation}}', 'ship_same_as_billing');
        }
    }
}
