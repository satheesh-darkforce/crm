<?php

namespace backend\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * One WhatsApp message sent from or received by the CRM.
 *
 * @property int         $id
 * @property int|null    $lead_id
 * @property string      $phone       digits with country code
 * @property int         $direction   DIR_IN | DIR_OUT
 * @property string      $msg_type    text | template | image | document | audio | video | location | …
 * @property string|null $body
 * @property string|null $template
 * @property string|null $wa_id
 * @property string      $status      sent | delivered | read | failed | received
 * @property string|null $error
 * @property int         $is_read
 * @property int|null    $created_by
 * @property string      $created_at
 * @property string|null $status_at
 */
class WhatsappMessage extends ActiveRecord
{
    public const DIR_IN  = 1;
    public const DIR_OUT = 2;

    /** Order in which delivery statuses may advance (a late "delivered" never undoes "read"). */
    public const STATUS_RANK = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];

    public static function tableName(): string
    {
        return 'whatsapp_message';
    }

    public function getCreatedBy(): ActiveQuery
    {
        return $this->hasOne(User::class, ['user_id' => 'created_by']);
    }

    public function isOutgoing(): bool
    {
        return (int)$this->direction === self::DIR_OUT;
    }
}
