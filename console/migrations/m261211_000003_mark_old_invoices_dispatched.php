<?php

use yii\db\Migration;

/**
 * Invoices confirmed before stock tracking existed were delivered long ago.
 * Mark them dispatched (no stock movement, dispatched_at left empty) so they do
 * not show as "awaiting dispatch" or hold back stock. Drafts are left alone.
 */
class m261211_000003_mark_old_invoices_dispatched extends Migration
{
    public function safeUp()
    {
        $this->update('{{%invoice}}', ['dispatch_status' => 1], ['and', ['status' => 1], ['dispatch_status' => 0], ['dispatched_at' => null]]);
    }

    public function safeDown()
    {
        $this->update('{{%invoice}}', ['dispatch_status' => 0], ['and', ['dispatch_status' => 1], ['dispatched_at' => null]]);
    }
}
