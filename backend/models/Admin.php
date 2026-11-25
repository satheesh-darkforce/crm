<?php

namespace backend\models;

use yii\db\ActiveRecord;

/**
 * Migrated from Yii1: Admin model
 * Profile row for admin logins (usertype=1). Yii1 refuses an admin login without one.
 *
 * Table: admin
 *
 * @property int    $id
 * @property int    $user_id
 * @property string $first_name
 * @property string $last_name
 * @property int    $status
 */
class Admin extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'admin';
    }

    public function rules(): array
    {
        return [
            [['user_id', 'first_name', 'last_name', 'status'], 'required'],
            [['user_id', 'status'], 'integer'],
            [['first_name', 'last_name'], 'string', 'max' => 255],
        ];
    }

    public function getUser(): \yii\db\ActiveQuery
    {
        return $this->hasOne(User::class, ['user_id' => 'user_id']);
    }
}
