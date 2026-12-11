<?php

use yii\db\Migration;

/**
 * Stock management for catalogue products.
 *
 *  - delivery_product_details.stock_qty  quantity on hand (in the product's unit)
 *  - delivery_product_details.min_stock  low-stock alert level (null = no alert)
 *  - invoice.dispatch_status / dispatched_at / dispatched_by
 *        stock leaves only when an invoice is marked dispatched
 *  - stock_movement  every change to stock_qty, with the balance after it (history)
 *
 * Columns are added last so MariaDB adds them in place (no table rebuild).
 */
class m261211_000002_stock_management extends Migration
{
    public function safeUp()
    {
        $product = $this->db->getTableSchema('{{%delivery_product_details}}', true);
        if (!isset($product->columns['stock_qty'])) {
            $this->addColumn('{{%delivery_product_details}}', 'stock_qty',
                $this->decimal(12, 3)->notNull()->defaultValue(0)->comment('Quantity on hand'));
        }
        if (!isset($product->columns['min_stock'])) {
            $this->addColumn('{{%delivery_product_details}}', 'min_stock',
                $this->decimal(12, 3)->null()->comment('Alert when stock falls to this level'));
        }

        $invoice = $this->db->getTableSchema('{{%invoice}}', true);
        if (!isset($invoice->columns['dispatch_status'])) {
            $this->addColumn('{{%invoice}}', 'dispatch_status',
                $this->tinyInteger(1)->notNull()->defaultValue(0)->comment('1 = goods dispatched, stock reduced'));
        }
        if (!isset($invoice->columns['dispatched_at'])) {
            $this->addColumn('{{%invoice}}', 'dispatched_at', $this->dateTime()->null());
        }
        if (!isset($invoice->columns['dispatched_by'])) {
            $this->addColumn('{{%invoice}}', 'dispatched_by', $this->bigInteger()->null());
        }

        if ($this->db->getTableSchema('{{%stock_movement}}', true) === null) {
            $this->createTable('{{%stock_movement}}', [
                'id'            => $this->bigPrimaryKey(),
                'product_id'    => $this->bigInteger()->notNull(),
                'movement_type' => $this->tinyInteger()->notNull()->comment('1 opening, 2 stock in, 3 dispatch, 4 dispatch undone, 5 adjustment'),
                'qty_change'    => $this->decimal(12, 3)->notNull()->comment('+ in, - out'),
                'balance_after' => $this->decimal(12, 3)->notNull(),
                'ref_type'      => $this->string(20)->null()->comment('invoice'),
                'ref_id'        => $this->bigInteger()->null(),
                'ref_no'        => $this->string(60)->null(),
                'note'          => $this->string(500)->null(),
                'created_by'    => $this->bigInteger()->null(),
                'created_at'    => $this->dateTime()->notNull(),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $this->createIndex('idx_stock_movement_product', '{{%stock_movement}}', ['product_id', 'id']);
            $this->createIndex('idx_stock_movement_ref', '{{%stock_movement}}', ['ref_type', 'ref_id']);
            $this->createIndex('idx_stock_movement_created', '{{%stock_movement}}', 'created_at');
        }
    }

    public function safeDown()
    {
        $this->dropTable('{{%stock_movement}}');
        $this->dropColumn('{{%invoice}}', 'dispatched_by');
        $this->dropColumn('{{%invoice}}', 'dispatched_at');
        $this->dropColumn('{{%invoice}}', 'dispatch_status');
        $this->dropColumn('{{%delivery_product_details}}', 'min_stock');
        $this->dropColumn('{{%delivery_product_details}}', 'stock_qty');
    }
}
