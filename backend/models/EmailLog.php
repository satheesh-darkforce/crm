<?php

namespace backend\models;

use yii\db\ActiveRecord;

/**
 * One email sent from the CRM (mail history).
 *
 * @property int         $id
 * @property string|null $related_type  invoice | quotation | client
 * @property int|null    $related_id
 * @property int|null    $client_id
 * @property string      $purpose       send | reminder | follow_up | custom
 * @property string      $to_email      comma-separated
 * @property string|null $cc
 * @property string      $subject
 * @property string      $body
 * @property string|null $attachments   JSON [{name, file, size, type}]
 * @property string      $status        sent | saved | failed
 * @property string|null $error
 * @property int|null    $sent_by
 * @property string      $created_at
 */
class EmailLog extends ActiveRecord
{
    public const PURPOSES = ['send' => 'Sent document', 'reminder' => 'Payment reminder', 'follow_up' => 'Follow-up', 'custom' => 'Email'];
    public const STATUSES = ['sent' => ['Sent', 'success'], 'saved' => ['Saved only (email not set up)', 'warning'], 'failed' => ['Failed', 'danger']];

    public static function tableName(): string
    {
        return 'email_log';
    }

    public function attachmentList(): array
    {
        $a = json_decode((string) $this->attachments, true);
        return is_array($a) ? $a : [];
    }

    public function getStatusPill(): array
    {
        return self::STATUSES[$this->status] ?? [$this->status, 'neutral'];
    }

    public function getPurposeLabel(): string
    {
        return self::PURPOSES[$this->purpose] ?? 'Email';
    }

    public function getClient(): \yii\db\ActiveQuery
    {
        return $this->hasOne(ClientModel::class, ['id' => 'client_id']);
    }

    public function getSender(): \yii\db\ActiveQuery
    {
        return $this->hasOne(User::class, ['user_id' => 'sent_by']);
    }

    /** History for one document, newest first. */
    public static function forDocument(string $type, int $id, int $limit = 20): array
    {
        return static::find()->where(['related_type' => $type, 'related_id' => $id])->orderBy(['id' => SORT_DESC])->limit($limit)->all();
    }
}
