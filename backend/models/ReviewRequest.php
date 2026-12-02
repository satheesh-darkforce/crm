<?php

namespace backend\models;

use yii\db\ActiveRecord;

/**
 * A personal review link sent to a CRM client (optionally for one invoice).
 * The public page reads the token, greets the customer and links the submission back.
 *
 * @property int         $id
 * @property int         $review_page_id
 * @property int|null    $client_id
 * @property int|null    $invoice_id
 * @property string      $token
 * @property string|null $customer_name
 * @property string|null $customer_phone
 * @property string      $channel        link | whatsapp | email
 * @property string|null $opened_at
 * @property int|null    $submission_id
 * @property int         $status
 * @property string      $created_at
 * @property int|null    $created_by
 */
class ReviewRequest extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'review_request';
    }

    public static function findByToken(?string $token): ?self
    {
        if (!is_string($token) || !preg_match('/^[A-Za-z0-9_-]{16,40}$/', $token)) {
            return null;
        }
        return static::findOne(['token' => $token, 'status' => 1]);
    }

    public function getPage(): \yii\db\ActiveQuery
    {
        return $this->hasOne(ReviewPage::class, ['id' => 'review_page_id']);
    }

    public function getClient(): \yii\db\ActiveQuery
    {
        return $this->hasOne(ClientModel::class, ['id' => 'client_id']);
    }

    public function getInvoice(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Invoice::class, ['id' => 'invoice_id']);
    }

    public function getSubmission(): \yii\db\ActiveQuery
    {
        return $this->hasOne(ReviewSubmission::class, ['id' => 'submission_id']);
    }
}
