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
 * @property string|null $media_id    WhatsApp's id for an attached file
 * @property string|null $media_mime
 * @property string|null $media_name  original file name
 * @property int|null    $media_size  bytes
 * @property string|null $media_path  CRM copy, relative to WhatsappMessage::mediaRoot()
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

    /** Message types that carry a file. */
    public const MEDIA_TYPES = ['image', 'document', 'audio', 'video', 'sticker'];

    /** Folder that holds the CRM's copies of WhatsApp files (not web-accessible; served by whatsapp/media). */
    public static function mediaRoot(): string
    {
        return \Yii::getAlias('@backend/runtime/whatsapp-media');
    }

    public function hasMedia(): bool
    {
        return in_array($this->msg_type, self::MEDIA_TYPES, true) && ($this->media_id || $this->media_path);
    }

    /** image | video | audio | document (stickers show as images). */
    public function mediaKind(): string
    {
        return match ($this->msg_type) {
            'image', 'sticker' => 'image',
            'video'            => 'video',
            'audio'            => 'audio',
            default            => 'document',
        };
    }

    /** Full path of the CRM copy, or null when it has not been downloaded yet. */
    public function mediaFile(): ?string
    {
        if (!$this->media_path) {
            return null;
        }
        $file = self::mediaRoot() . '/' . $this->media_path;
        return is_file($file) ? $file : null;
    }

    /** File name to show / download as. */
    public function mediaFileName(): string
    {
        if ($this->media_name) {
            return $this->media_name;
        }
        $ext = [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/3gpp' => '3gp',
            'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/aac' => 'aac', 'audio/amr' => 'amr',
            'application/pdf' => 'pdf',
        ][strtok((string)$this->media_mime, ';')] ?? 'bin';
        return 'whatsapp-' . $this->mediaKind() . '-' . $this->id . '.' . $ext;
    }

    /** "1.2 MB" */
    public function mediaSizeLabel(): string
    {
        $b = (int)$this->media_size;
        if ($b <= 0) { return ''; }
        return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, (int)round($b / 1024)) . ' KB';
    }
}
