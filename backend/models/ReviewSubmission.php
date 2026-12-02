<?php

namespace backend\models;

use backend\components\Reviews;
use yii\db\ActiveRecord;

/**
 * One rating / review / complaint from a public review page (ReviewHub "submission").
 *
 * @property int         $id
 * @property int         $review_page_id
 * @property string|null $branch
 * @property int         $rating
 * @property string|null $services
 * @property string|null $topics
 * @property string|null $message
 * @property string|null $customer_name
 * @property string|null $customer_phone
 * @property string|null $project_name
 * @property int         $google_clicked
 * @property string      $status        new | contacted | resolved
 * @property string|null $staff_notes
 * @property string|null $ip_hash
 * @property int|null    $client_id     CRM client (from a personal review link)
 * @property int|null    $invoice_id
 * @property int|null    $review_request_id
 * @property string      $created_at
 * @property string|null $updated_at
 * @property int|null    $updated_by
 */
class ReviewSubmission extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'review_submission';
    }

    public function rules(): array
    {
        return [
            [['status'], 'in', 'range' => array_keys(Reviews::STATUSES)],
            [['staff_notes'], 'string', 'max' => 5000],
            [['staff_notes'], 'trim'],
            [['staff_notes'], 'default', 'value' => null],
        ];
    }

    public function attributeLabels(): array
    {
        return ['status' => 'Status', 'staff_notes' => 'Notes for the team'];
    }

    public function isComplaint(): bool
    {
        return (int) $this->rating < Reviews::HAPPY_FROM;
    }

    public function getStatusLabel(): string
    {
        return Reviews::STATUSES[$this->status] ?? (string) $this->status;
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

    public function getRequest(): \yii\db\ActiveQuery
    {
        return $this->hasOne(ReviewRequest::class, ['id' => 'review_request_id']);
    }
}
