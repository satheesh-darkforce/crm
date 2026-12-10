<?php

namespace backend\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * One image of a product. A product may have up to Product::MAX_IMAGES; the one
 * with the lowest sort_order is the main image (mirrored into Product::$image).
 *
 * @property int         $id
 * @property int         $product_id
 * @property string      $image       web path, e.g. /uploads/products/product_….jpg
 * @property int         $sort_order
 * @property string|null $created_at
 * @property int|null    $created_by
 */
class ProductImage extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'product_image';
    }

    public function rules(): array
    {
        return [
            [['product_id', 'image'], 'required'],
            [['product_id', 'sort_order'], 'integer'],
            [['image'], 'string', 'max' => 255],
        ];
    }

    public function beforeSave($insert): bool
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        if ($insert) {
            $this->created_at = date('Y-m-d H:i:s');
            $this->created_by = Yii::$app->has('user') && !Yii::$app->user->isGuest ? (int)Yii::$app->user->id : null;
        }
        return true;
    }

    /** Absolute file path on disk (for the PDF), or null when the file is missing. */
    public function getFilePath(): ?string
    {
        $path = Yii::getAlias('@backend/web') . '/' . ltrim($this->image, '/');
        return is_file($path) ? $path : null;
    }

    /** URL for <img src>. */
    public function getUrl(): string
    {
        return Yii::getAlias('@web') . $this->image;
    }
}
