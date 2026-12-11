<?php

namespace backend\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * One change to a product's stock — the stock history.
 * Rows are written only by backend\components\Stock and never edited.
 *
 * @property int         $id
 * @property int         $product_id
 * @property int         $movement_type   self::TYPE_*
 * @property string      $qty_change      + in, - out
 * @property string      $balance_after   stock on hand after this change
 * @property string|null $ref_type        'invoice'
 * @property int|null    $ref_id
 * @property string|null $ref_no          invoice number at the time
 * @property string|null $note
 * @property int|null    $created_by
 * @property string      $created_at
 *
 * @property Product   $product
 * @property User|null $creator
 */
class StockMovement extends ActiveRecord
{
    const TYPE_OPENING    = 1;
    const TYPE_IN         = 2;
    const TYPE_DISPATCH   = 3;
    const TYPE_UNDISPATCH = 4;
    const TYPE_ADJUST     = 5;
    const TYPE_UNIT       = 6;

    public static function tableName(): string
    {
        return 'stock_movement';
    }

    /** type => [label, tone] (tone = ui-pill colour). */
    public static function typeInfo(): array
    {
        return [
            self::TYPE_OPENING    => ['Opening stock', 'accent'],
            self::TYPE_IN         => ['Stock in', 'success'],
            self::TYPE_DISPATCH   => ['Dispatched', 'danger'],
            self::TYPE_UNDISPATCH => ['Dispatch undone', 'warning'],
            self::TYPE_ADJUST     => ['Adjustment', 'neutral'],
            self::TYPE_UNIT       => ['Unit changed', 'accent'],
        ];
    }

    public static function typeOptions(): array
    {
        return array_map(fn($i) => $i[0], self::typeInfo());
    }

    public function getTypeLabel(): string
    {
        return self::typeInfo()[(int)$this->movement_type][0] ?? 'Change';
    }

    public function getTypeTone(): string
    {
        return self::typeInfo()[(int)$this->movement_type][1] ?? 'neutral';
    }

    public function getProduct(): ActiveQuery
    {
        return $this->hasOne(Product::class, ['id' => 'product_id']);
    }

    public function getCreator(): ActiveQuery
    {
        return $this->hasOne(User::class, ['user_id' => 'created_by']);
    }
}
