<?php

namespace backend\components;

use backend\models\Lead;
use backend\models\WhatsappMessage;
use yii\data\ActiveDataProvider;
use yii\db\Query;

/**
 * WhatsApp inbox: every conversation (one per phone number), newest first, with
 * its unread count and the lead it belongs to. Shown at whatsapp/index and as the
 * unread badge on the sidebar link.
 *
 * Who sees what follows the leads rules (LeadAccess): people who may see all
 * leads see every conversation, including numbers that are not a lead yet;
 * everyone else sees only conversations linked to leads they work on.
 */
class WhatsAppInbox
{
    private const TABLE = 'whatsapp_message';

    /**
     * Conversations page by page. Each row: phone, last_id, unread, total.
     * Pass the rows to hydrate() for the last message and the lead.
     */
    public static function conversations(string $q = '', bool $unreadOnly = false, int $pageSize = 25): ActiveDataProvider
    {
        $query = (new Query())
            ->select([
                'phone',
                'last_id' => 'MAX(id)',
                'unread'  => 'SUM(CASE WHEN direction = ' . WhatsappMessage::DIR_IN . ' AND is_read = 0 THEN 1 ELSE 0 END)',
                'total'   => 'COUNT(*)',
            ])
            ->from(self::TABLE)
            ->groupBy('phone');

        if (($visible = self::visiblePhones()) !== null) {
            $query->andWhere(['phone' => $visible]);
        }

        if ($q !== '') {
            $or = ['or',
                // name / company of the linked lead
                ['phone' => (new Query())->select('phone')->from(self::TABLE)->where(['lead_id' =>
                    Lead::find()->select('id')->where(['or', ['like', 'client_name', $q], ['like', 'company_name', $q]]),
                ])],
                // words in any message
                ['phone' => (new Query())->select('phone')->from(self::TABLE)->where(['like', 'body', $q])],
            ];
            $digits = preg_replace('/\D+/', '', $q);
            if (strlen($digits) >= 3) {
                $or[] = ['like', 'phone', $digits];
            }
            $query->andWhere($or);
        }

        if ($unreadOnly) {
            $query->having(['>', 'unread', 0]);
        }

        return new ActiveDataProvider([
            'query'      => $query->orderBy(['last_id' => SORT_DESC]),
            'pagination' => ['pageSize' => $pageSize],
            'sort'       => false,
        ]);
    }

    /**
     * Adds 'last' (WhatsappMessage) and 'lead' (Lead|null) to each conversation row.
     * A lead is only attached when the current user may open it.
     */
    public static function hydrate(array $rows): array
    {
        if (!$rows) {
            return [];
        }
        $phones = array_column($rows, 'phone');
        $last   = WhatsappMessage::find()->where(['id' => array_column($rows, 'last_id')])->indexBy('id')->all();

        // The lead of each number: the one its latest linked message belongs to.
        $links = (new Query())->select(['phone', 'lead_id'])->from(self::TABLE)
            ->where(['phone' => $phones])->andWhere(['not', ['lead_id' => null]]);
        if (($allowed = self::allowedLeadIds()) !== null) {
            $links->andWhere(['lead_id' => $allowed]);
        }
        $leadOf = [];
        foreach ($links->orderBy(['id' => SORT_DESC])->all() as $l) {
            $leadOf[$l['phone']] ??= (int)$l['lead_id'];
        }
        $leads = $leadOf ? Lead::find()->where(['id' => array_values($leadOf)])
            ->andWhere(['!=', 'status', Lead::STATUS_DELETED])->indexBy('id')->all() : [];

        foreach ($rows as &$r) {
            $r['last'] = $last[$r['last_id']] ?? null;
            $r['lead'] = isset($leadOf[$r['phone']]) ? ($leads[$leadOf[$r['phone']]] ?? null) : null;
            // Messages that arrived before the lead was added: find it by number (all-leads users only).
            if ($r['lead'] === null && LeadAccess::canSeeAllLeads()) {
                $r['lead'] = WhatsApp::findLeadByPhone((string)$r['phone']);
            }
            $r['unread'] = (int)$r['unread'];
            $r['total']  = (int)$r['total'];
        }
        return $rows;
    }

    /**
     * The lead a number belongs to that the current user may open, or null:
     * the lead of its latest linked message, else a lead with that number.
     */
    public static function leadForPhone(string $phone): ?Lead
    {
        $ids = (new Query())->select('lead_id')->from(self::TABLE)
            ->where(['phone' => $phone])->andWhere(['not', ['lead_id' => null]])
            ->orderBy(['id' => SORT_DESC])->column();
        $candidates = array_unique(array_map('intval', $ids));
        if ($byNumber = WhatsApp::findLeadByPhone($phone)) {
            $candidates[] = (int)$byNumber->id;
        }
        foreach (array_unique($candidates) as $id) {
            $lead = Lead::find()->where(['id' => $id])->andWhere(['!=', 'status', Lead::STATUS_DELETED])->one();
            if ($lead && LeadAccess::canAccess($lead)) {
                return $lead;
            }
        }
        return null;
    }

    /** Whether the current user may chat with numbers that are not (their) leads. */
    public static function canChatAnyNumber(): bool
    {
        return LeadAccess::canSeeAllLeads();
    }

    /** Unread received messages the current user can see (sidebar badge). */
    public static function unreadCount(): int
    {
        $query = (new Query())->from(self::TABLE)
            ->where(['direction' => WhatsappMessage::DIR_IN, 'is_read' => 0]);
        if (($visible = self::visiblePhones()) !== null) {
            $query->andWhere(['phone' => $visible]);
        }
        return (int)$query->count();
    }

    /** Subquery of phone numbers the user may see, or null for all of them. */
    private static function visiblePhones(): ?Query
    {
        $allowed = self::allowedLeadIds();
        return $allowed === null ? null
            : (new Query())->select('phone')->from(self::TABLE)->where(['lead_id' => $allowed]);
    }

    /** Subquery of lead ids the user works on, or null when they may see all leads. */
    private static function allowedLeadIds(): ?Query
    {
        if (LeadAccess::canSeeAllLeads()) {
            return null;
        }
        return LeadAccess::scopeToUser(Lead::find()->alias('lead')->select('lead.id')
            ->where(['!=', 'lead.status', Lead::STATUS_DELETED]));
    }
}
