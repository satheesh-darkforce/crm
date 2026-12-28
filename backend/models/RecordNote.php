<?php

namespace backend\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * A quick note on a lead or a project (the Notes timeline on their view pages).
 *
 * Table: record_note
 *
 * @property int         $id
 * @property string      $entity       'lead' | 'project'
 * @property int         $entity_id
 * @property string      $note
 * @property int|null    $created_by   user_id
 * @property string      $created_date
 * @property string|null $updated_date
 * @property int         $status       1 active, 0 deleted
 *
 * @property User|null   $createdBy
 */
class RecordNote extends ActiveRecord
{
    const ENTITY_LEAD    = 'lead';
    const ENTITY_PROJECT = 'project';

    const MAX_LENGTH = 2000;

    /** One-click notes on the lead page (old admin panel's buttons). Label => note text. */
    const LEAD_QUICK = [
        'No response, pinged on WhatsApp'   => 'No response on call. Sent a follow-up message on WhatsApp.',
        'Switched off'                      => 'Tried calling, but the phone is switched off.',
        'Not answering'                     => 'Tried calling, but there was no answer.',
        'Busy'                              => 'Tried calling, but the number was busy.',
        'Rejecting the call'                => 'Tried calling, but the client is rejecting the call.',
        'Spoken - details shared'           => 'Had a conversation with the client. Shared all required details.',
        'Client will check and update'      => 'Shared details with the client. Waiting for their feedback or confirmation.',
        'Quotation shared - yet to confirm' => 'Quotation has been shared with the client. Awaiting confirmation or next steps.',
    ];

    /** One-click notes on the project page. */
    const PROJECT_QUICK = [
        'No response, pinged on WhatsApp' => 'No response on call. Sent a follow-up message on WhatsApp.',
        'Not answering'                   => 'Tried calling, but there was no answer.',
        'Site visit done'                 => 'Site visit completed. Measurements and requirements noted.',
        'Material dispatched'             => 'Material has been dispatched to the site.',
        'Installation started'            => 'Installation work has started at the site.',
        'Installation completed'          => 'Installation completed and handed over to the client.',
        'Payment follow-up done'          => 'Followed up with the client on the pending payment.',
    ];

    public static function tableName(): string
    {
        return 'record_note';
    }

    public function rules(): array
    {
        return [
            [['note'], 'trim'],
            [['entity', 'entity_id', 'note'], 'required', 'message' => 'Type a note first.'],
            [['entity'], 'in', 'range' => [self::ENTITY_LEAD, self::ENTITY_PROJECT]],
            [['entity_id', 'created_by', 'status'], 'integer'],
            [['note'], 'string', 'max' => self::MAX_LENGTH, 'tooLong' => 'Notes can be at most ' . self::MAX_LENGTH . ' characters.'],
        ];
    }

    public function getCreatedBy(): \yii\db\ActiveQuery
    {
        return $this->hasOne(User::class, ['user_id' => 'created_by']);
    }

    /** Active notes of a record, newest first. */
    public static function listFor(string $entity, int $id): array
    {
        return static::find()
            ->with('createdBy')
            ->where(['entity' => $entity, 'entity_id' => $id, 'status' => 1])
            ->orderBy(['id' => SORT_DESC])
            ->all();
    }

    public static function add(string $entity, int $id, string $text): self
    {
        $note = new static([
            'entity'       => $entity,
            'entity_id'    => $id,
            'note'         => $text,
            'created_by'   => (int)Yii::$app->user->id,
            'created_date' => date('Y-m-d H:i:s'),
            'status'       => 1,
        ]);
        $note->save();
        return $note;
    }

    /** Only the author may edit a note. */
    public function canEdit(): bool
    {
        return (int)$this->created_by === (int)Yii::$app->user->id;
    }

    /** JSON shape the view's script renders. */
    public function toClient(): array
    {
        return [
            'id'      => (int)$this->id,
            'note'    => (string)$this->note,
            'author'  => $this->createdBy ? Lead::userLabel($this->createdBy) : 'Unknown',
            'when'    => self::relative($this->created_date),
            'at'      => date('d M Y, h:i a', strtotime($this->created_date)),
            'edited'  => $this->updated_date !== null,
            'canEdit' => $this->canEdit(),
        ];
    }

    /** "5 minutes ago" for recent notes, the date after a day. */
    public static function relative(?string $dateTime): string
    {
        $ts = $dateTime ? strtotime($dateTime) : false;
        if (!$ts) {
            return '';
        }
        $diff = time() - $ts;
        if ($diff < 60) {
            return 'just now';
        }
        if ($diff < 3600) {
            $m = intdiv($diff, 60);
            return $m . ' minute' . ($m === 1 ? '' : 's') . ' ago';
        }
        if ($diff < 86400) {
            $h = intdiv($diff, 3600);
            return $h . ' hour' . ($h === 1 ? '' : 's') . ' ago';
        }
        return date('d M Y', $ts);
    }
}
