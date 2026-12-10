<?php

use yii\db\Migration;

/**
 * Several images per product (product gallery). The first image is also kept in
 * delivery_product_details.image so lists and older screens keep showing it.
 *
 * Existing single images are copied in as each product's first image.
 */
class m261206_000001_product_images extends Migration
{
    public function safeUp()
    {
        if ($this->db->getTableSchema('{{%product_image}}', true) === null) {
            // Index declared inline: one CREATE, no table rebuild afterwards.
            $this->execute("CREATE TABLE {{%product_image}} (
                `id` INT NOT NULL AUTO_INCREMENT,
                `product_id` INT NOT NULL COMMENT 'delivery_product_details.id',
                `image` VARCHAR(255) NOT NULL COMMENT 'Web path under /uploads/products',
                `sort_order` INT NOT NULL DEFAULT 0 COMMENT 'Lowest first; the first image is the main one',
                `created_at` DATETIME NULL,
                `created_by` BIGINT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_product_image_product` (`product_id`, `sort_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        $this->execute("INSERT INTO {{%product_image}} (product_id, image, sort_order, created_at, created_by)
            SELECT p.id, p.image, 0, COALESCE(p.updated_at, NOW()), p.updated_by
            FROM {{%delivery_product_details}} p
            WHERE p.image IS NOT NULL AND p.image <> ''
              AND NOT EXISTS (SELECT 1 FROM {{%product_image}} i WHERE i.product_id = p.id)");
    }

    public function safeDown()
    {
        $this->dropTable('{{%product_image}}');
    }
}
