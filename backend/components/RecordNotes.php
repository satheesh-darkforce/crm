<?php

namespace backend\components;

use backend\models\RecordNote;
use Yii;

/**
 * Notes timeline on the lead and project view pages: the AJAX add / edit
 * handlers both controllers share. The caller checks the user may open the
 * record before calling.
 */
class RecordNotes
{
    /** Add a note; returns the JSON answer for the page. */
    public static function add(string $entity, int $entityId): array
    {
        $text = self::postedText();
        if ($text === '') {
            return ['success' => false, 'message' => 'Type a note first.'];
        }
        $note = RecordNote::add($entity, $entityId, $text);
        if ($note->hasErrors()) {
            return ['success' => false, 'message' => implode(' ', $note->getFirstErrors())];
        }
        return ['success' => true, 'message' => 'Note added.', 'note' => $note->toClient()];
    }

    /**
     * Edit a note. $belongs(int $entityId) must throw / fail when the user may
     * not open the record the note is on.
     */
    public static function update(string $entity, callable $belongs): array
    {
        $note = RecordNote::findOne(['id' => (int)Yii::$app->request->post('note_id'), 'entity' => $entity, 'status' => 1]);
        if (!$note) {
            return ['success' => false, 'message' => 'This note no longer exists. Refresh the page.'];
        }
        $belongs((int)$note->entity_id);
        if (!$note->canEdit()) {
            return ['success' => false, 'message' => 'You can edit only your own notes.'];
        }
        $text = self::postedText();
        if ($text === '') {
            return ['success' => false, 'message' => 'A note cannot be empty.'];
        }
        $note->note         = $text;
        $note->updated_date = date('Y-m-d H:i:s');
        if (!$note->save()) {
            return ['success' => false, 'message' => implode(' ', $note->getFirstErrors())];
        }
        return ['success' => true, 'message' => 'Note updated.', 'note' => $note->toClient()];
    }

    /** Notes of a record as the page script expects them. */
    public static function forClient(string $entity, int $entityId): array
    {
        return array_map(fn(RecordNote $n) => $n->toClient(), RecordNote::listFor($entity, $entityId));
    }

    private static function postedText(): string
    {
        $v = Yii::$app->request->post('note', '');
        return is_string($v) ? trim($v) : '';
    }
}
