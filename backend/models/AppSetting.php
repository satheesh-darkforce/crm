<?php

namespace backend\models;

use yii\db\ActiveRecord;

/**
 * One Company Settings value (Settings → Company Settings). Read and written
 * through backend\components\Settings, never directly.
 *
 * Table: app_setting
 *
 * @property int         $id
 * @property string      $key
 * @property string|null $value
 * @property string|null $updated_at
 * @property int|null    $updated_by
 */
class AppSetting extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'app_setting';
    }

    public function rules(): array
    {
        return [
            [['key'], 'required'],
            [['key'], 'string', 'max' => 64],
            [['value'], 'string'],
            [['updated_by'], 'integer'],
            [['updated_at'], 'safe'],
        ];
    }
}
