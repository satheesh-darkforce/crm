<?php

namespace backend\models;

use yii\db\ActiveRecord;

/**
 * A file uploaded on the project view (Attachments tab).
 *
 * Table: project_attachment
 *
 * @property int         $id
 * @property int         $project_id
 * @property string      $attachment_path  /uploads/project_attachments/…
 * @property string|null $file_name        original name
 * @property string|null $type             extension
 * @property int|null    $created_by
 * @property string      $created_date
 * @property int         $status           1 active, 0 deleted
 *
 * @property User|null   $createdBy
 */
class ProjectAttachment extends ActiveRecord
{
    const IMAGE_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public static function tableName(): string
    {
        return 'project_attachment';
    }

    public function rules(): array
    {
        return [
            [['project_id', 'attachment_path', 'created_date'], 'required'],
            [['project_id', 'created_by', 'status'], 'integer'],
            [['attachment_path', 'file_name'], 'string', 'max' => 255],
            [['type'], 'string', 'max' => 20],
        ];
    }

    public function getCreatedBy(): \yii\db\ActiveQuery
    {
        return $this->hasOne(User::class, ['user_id' => 'created_by']);
    }

    public function isImage(): bool
    {
        return in_array(strtolower((string)$this->type), self::IMAGE_TYPES, true);
    }

    public function getDisplayName(): string
    {
        return $this->file_name ?: basename((string)$this->attachment_path);
    }
}
