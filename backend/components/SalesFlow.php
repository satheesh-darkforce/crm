<?php

namespace backend\components;

use backend\models\ClientModel;
use backend\models\ClientQuotation;
use backend\models\Invoice;
use backend\models\Lead;
use backend\models\LeadFollowers;
use backend\models\Product;
use common\components\UserAccess;
use Yii;
use yii\helpers\Url;

/**
 * The sales chain in one place: Lead → Client → Quotation → Invoice → Payment.
 *
 *  - clientForLead()      a lead's client: linked one, else same phone, else created from the lead
 *  - suggestedLines()     quotation lines from the lead's products of interest × site area
 *  - onQuoteSaved() / onQuoteStatus() / onInvoiceConfirmed()
 *                         keep the lead's status in step and note it in the lead history
 *  - timeline()           activity of a client or lead across all modules
 *  - attention()          what needs doing next (dashboard)
 */
class SalesFlow
{
    // ── Lead → Client ─────────────────────────────────────────────────

    /** Last 10 digits of a phone number ('' when shorter). */
    public static function phoneKey(?string $phone): string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        return strlen($d) >= 10 ? substr($d, -10) : '';
    }

    /** An existing active client with the lead's phone number, or null. */
    public static function findClientByPhone(?string $phone): ?ClientModel
    {
        $key = self::phoneKey($phone);
        if ($key === '') {
            return null;
        }
        return ClientModel::find()->where(['status' => 1])
            ->andWhere(['like', 'phone', $key])
            ->orderBy(['id' => SORT_DESC])->one();
    }

    /**
     * The client for a lead: the linked one, else an existing client with the same phone,
     * else a new client made from the lead (no portal login). Links lead.client_id.
     * Returns [client|null, created(bool), errors(string[])].
     */
    public static function clientForLead(Lead $lead): array
    {
        if ($lead->client_id && ($c = ClientModel::findOne(['id' => $lead->client_id, 'status' => 1]))) {
            return [$c, false, []];
        }
        $client  = self::findClientByPhone($lead->contact_no);
        $created = false;
        if (!$client) {
            $digits = fn($p) => preg_replace('/^(?:91|0)(?=\d{10}$)/', '', preg_replace('/\D/', '', (string) $p));
            $client = new ClientModel([
                'client_name'           => $lead->client_name,
                'company_name'          => $lead->company_name ?: $lead->client_name,
                'contact_person'        => $lead->contact_person_name ?: $lead->client_name,
                'address'               => $lead->address ?: '-',
                'phone'                 => $digits($lead->contact_no),
                'alt_phone'             => $digits($lead->contact_no2),
                'email_id'              => $lead->email ?: '',
                'client_type'           => ClientModel::TYPE_INTRASTATE, // Karnataka; change on the client if the site is elsewhere
                'tax_exemption'         => 0,
                'gst_registration_type' => ClientModel::GST_REG_CONSUMER,
                'status'                => 1,
            ]);
            // Leads may lack an e-mail / address; the client form asks for them later.
            $client->validate();
            $blocking = array_diff(array_keys($client->getErrors()), ['email_id', 'address', 'contact_person', 'company_name']);
            if ($blocking) {
                return [null, false, array_values(array_map(fn($a) => $client->getFirstError($a), $blocking))];
            }
            if (!$client->saveWithLogin(null)) {
                return [null, false, ['The client could not be saved.']];
            }
            $created = true;
        }
        $lead->updateAttributes(['client_id' => $client->id]);
        if ($created) {
            self::note($lead, 'Client created from this lead', 'Client ' . $client->client_name . ' was created to send a quotation.');
        }
        return [$client, $created, []];
    }

    // ── Suggested quotation lines ─────────────────────────────────────

    /**
     * One line per product of interest: the product most often quoted in that category
     * (else the first active one), quantity = site area when the units match, plus the
     * service most often quoted together with it (installation, base preparation…).
     */
    public static function suggestedLines(Lead $lead): array
    {
        $catIds = array_map('intval', (array) $lead->getInterests()->select('id')->column());
        $lines = [];
        $used  = [];
        foreach ($catIds as $catId) {
            $product = self::popularProduct($catId);
            if (!$product || isset($used[$product->id])) {
                continue;
            }
            $used[$product->id] = true;
            $qty = 1;
            if ($lead->site_area && (string) $lead->area_unit !== '' && strcasecmp((string) $lead->area_unit, (string) $product->units) === 0) {
                $qty = (float) $lead->site_area;
            }
            $lines[] = self::lineFor($product, $qty);
            $service = self::companionService((int) $product->id);
            if ($service && !isset($used[$service->id])) {
                $used[$service->id] = true;
                $lines[] = self::lineFor($service, strcasecmp((string) $service->units, (string) $product->units) === 0 ? $qty : 1);
            }
        }
        return $lines;
    }

    private static function popularProduct(int $catId): ?Product
    {
        $active = fn() => Product::find()->where(['category_id' => $catId, 'status' => 1, 'is_active' => 1]);
        $popularId = (new \yii\db\Query())->select('i.product_id')
            ->from(['i' => 'client_quotation_items'])
            ->innerJoin(['p' => 'delivery_product_details'], 'p.id = i.product_id AND p.status = 1 AND p.is_active = 1')
            ->where(['p.category_id' => $catId, 'p.item_type' => Product::TYPE_PRODUCT])
            ->groupBy('i.product_id')->orderBy(['COUNT(*)' => SORT_DESC, 'i.product_id' => SORT_ASC])->scalar();
        if ($popularId) {
            return Product::findOne($popularId);
        }
        return $active()->andWhere(['item_type' => Product::TYPE_PRODUCT])->orderBy(['id' => SORT_ASC])->one()
            ?: $active()->orderBy(['id' => SORT_ASC])->one();
    }

    /** The service quoted most often in the same quotations as $productId. */
    private static function companionService(int $productId): ?Product
    {
        $id = (new \yii\db\Query())->select('o.product_id')
            ->from(['i' => 'client_quotation_items'])
            ->innerJoin(['o' => 'client_quotation_items'], 'o.quote_id = i.quote_id AND o.product_id <> i.product_id')
            ->innerJoin(['p' => 'delivery_product_details'], 'p.id = o.product_id AND p.status = 1 AND p.is_active = 1')
            ->where(['i.product_id' => $productId, 'p.item_type' => Product::TYPE_SERVICE])
            ->groupBy('o.product_id')->orderBy(['COUNT(*)' => SORT_DESC])->scalar();
        return $id ? Product::findOne($id) : null;
    }

    private static function lineFor(Product $p, float $qty): array
    {
        // No saved price: leave the rate empty so it is entered on the quotation, not saved as 0.
        $priced  = $p->sale_price !== null && $p->sale_price !== '';
        $price   = $priced ? (float) $p->sale_price : 0.0;
        $gross   = round($qty * $price, 2);
        $gstRate = (float) $p->gst_rate;
        $gst     = round($gross * $gstRate / 100, 2);
        return [
            'product_id' => (int) $p->id, 'description' => (string) $p->item_name, 'hsn_sac' => (string) $p->hsn_code,
            'unit' => (string) $p->units, 'quantity' => $qty, 'unit_price' => $priced ? $price : '', 'discount_percent' => 0.0,
            'gst_rate' => $gstRate, 'gross' => $gross, 'discount_amount' => 0.0, 'taxable_amount' => $gross,
            'gst_amount' => $gst, 'line_total' => round($gross + $gst, 2),
        ];
    }

    // ── Keep the lead in step ─────────────────────────────────────────

    /** Move a lead forward only (never backwards, never out of Dropped). */
    private static function advance(Lead $lead, int $status, string $note, ?string $detail = null): void
    {
        $cur = (int) $lead->lead_status;
        if ($cur === Lead::LEAD_STATUS_DROPPED || $cur >= $status) {
            return;
        }
        $attrs = ['lead_status' => $status];
        if ($status === Lead::LEAD_STATUS_CONVERTED) {
            $attrs['converted_date_time'] = date('Y-m-d H:i:s');
            $attrs['is_client'] = 1;
        }
        $lead->updateAttributes($attrs);
        self::note($lead, $note, $detail);
    }

    /** A closed follow-up so the step shows in the lead's history. */
    public static function note(Lead $lead, string $subject, ?string $detail = null): void
    {
        $f = new LeadFollowers([
            'lead_id' => $lead->id, 'follow_up_date' => date('Y-m-d'), 'follow_up_time' => date('H:i:s'),
            'subject' => mb_substr($subject, 0, 255), 'description' => $detail ?? $subject, 'mode' => 2,
            'assigned_to' => $lead->assigned_to ?: Yii::$app->user->id, 'created_by' => Yii::$app->user->id ?: $lead->assigned_to,
            'created_date' => date('Y-m-d H:i:s'), 'followup_status' => LeadFollowers::FOLLOWUP_CLOSED,
            'read_status' => LeadFollowers::READ_READ, 'status' => 1,
        ]);
        $f->save(false);
    }

    /** New quotation for a lead → lead "Gave Quotation". */
    public static function onQuoteSaved(ClientQuotation $q): void
    {
        if ($q->lead_id && ($lead = Lead::findOne($q->lead_id))) {
            if ($q->client_id && !$lead->client_id) {
                $lead->updateAttributes(['client_id' => $q->client_id]);
            }
            self::advance($lead, Lead::LEAD_STATUS_GAVE_QUOTATION, 'Quotation ' . $q->quote_no . ' prepared',
                'Quotation ' . $q->quote_no . ' for ₹' . number_format((float) ($q->grand_total ?: $q->estimation_cost), 0) . '.');
        }
    }

    /** Quotation status changed: Sent → "Gave Quotation", Accepted → "Waiting for Payment". */
    public static function onQuoteStatus(ClientQuotation $q): void
    {
        if (!$q->lead_id || !($lead = Lead::findOne($q->lead_id))) {
            return;
        }
        $st = (int) $q->quote_status;
        if ($st === ClientQuotation::QS_SENT) {
            self::advance($lead, Lead::LEAD_STATUS_GAVE_QUOTATION, 'Quotation ' . $q->quote_no . ' sent');
        } elseif ($st === ClientQuotation::QS_ACCEPTED) {
            self::advance($lead, Lead::LEAD_STATUS_WAITING_PAYMENT, 'Quotation ' . $q->quote_no . ' accepted', 'Client accepted ' . $q->quote_no . ' — raise the invoice.');
        } elseif ($st === ClientQuotation::QS_REJECTED) {
            self::note($lead, 'Quotation ' . $q->quote_no . ' rejected', 'Revise the quotation or mark the lead dropped.');
        }
    }

    /** Invoice confirmed from a quotation → the lead is Converted. */
    public static function onInvoiceConfirmed(Invoice $inv): void
    {
        $q = $inv->quotation_id ? ClientQuotation::findOne($inv->quotation_id) : null;
        if ($q && $q->lead_id && ($lead = Lead::findOne($q->lead_id))) {
            if (!$lead->client_id) {
                $lead->updateAttributes(['client_id' => $inv->client_id]);
            }
            self::advance($lead, Lead::LEAD_STATUS_CONVERTED, 'Invoice ' . $inv->invoice_no . ' raised',
                'Invoice ' . $inv->invoice_no . ' for ₹' . number_format((float) $inv->net_total, 0) . ' — lead converted.');
        }
    }

    // ── Timeline ──────────────────────────────────────────────────────

    /**
     * Activity of a client (all its leads, quotations, invoices, payments) or of one lead,
     * newest first. Each item: [ts, icon, tone, title, detail, url].
     */
    public static function timeline(?int $clientId, ?int $leadId = null, int $limit = 25): array
    {
        $db = Yii::$app->db;
        $leadIds = $leadId ? [$leadId] : ($clientId ? array_map('intval', $db->createCommand('SELECT id FROM lead WHERE client_id = :c AND status <> 0', [':c' => $clientId])->queryColumn()) : []);
        if ($leadId && !$clientId) {
            $clientId = (int) $db->createCommand('SELECT client_id FROM lead WHERE id = :l', [':l' => $leadId])->queryScalar() ?: null;
        }
        $ev = [];
        $add = function ($ts, $icon, $tone, $title, $detail, $url) use (&$ev) {
            if ($ts) { $ev[] = ['ts' => strtotime((string) $ts), 'icon' => $icon, 'tone' => $tone, 'title' => $title, 'detail' => $detail, 'url' => $url]; }
        };
        $can = fn($r) => UserAccess::checkAccess($r);
        $sources = Lead::sourceOptions();

        if ($leadIds && $can('lead/view')) {
            foreach (Lead::find()->where(['id' => $leadIds])->all() as $l) {
                $add($l->created_date, 'bolt', 'accent', 'Lead added: ' . $l->client_name, trim(($sources[(int) $l->lead_source] ?? '') . ($l->subject ? ' · ' . $l->subject : ''), ' ·'), Url::to(['/lead/view', 'id' => $l->id]));
            }
            $fus = LeadFollowers::find()->where(['lead_id' => $leadIds, 'status' => 1])->orderBy(['id' => SORT_DESC])->limit(40)->all();
            foreach ($fus as $f) {
                $open = (int) $f->followup_status === LeadFollowers::FOLLOWUP_OPEN;
                $when = $open ? $f->created_date : ($f->follow_up_date . ' ' . $f->follow_up_time);
                $add($when, $open ? 'calendar-day' : 'comment-dots', $open ? 'warning' : 'neutral',
                    $open ? 'Follow-up planned for ' . date('d M, h:i a', strtotime($f->follow_up_date . ' ' . $f->follow_up_time)) : (string) $f->subject,
                    $open ? (string) $f->subject : ($f->description !== $f->subject ? (string) $f->description : ''), Url::to(['/lead/view', 'id' => $f->lead_id]));
            }
        }
        if ($clientId && $can('client-quotation/view')) {
            foreach (ClientQuotation::find()->where(['client_id' => $clientId, 'status' => [1, 2]])->all() as $q) {
                [$pill] = $q->getQuoteStatusPill();
                $add($q->created_at ?: $q->quote_date, 'file-signature', 'accent', 'Quotation ' . $q->quote_no . ' — ' . $pill,
                    ($q->project_name ? $q->project_name . ' · ' : '') . '₹' . number_format((float) ($q->grand_total ?: $q->estimation_cost), 0), Url::to(['/client-quotation/view', 'id' => $q->id]));
            }
        }
        if ($clientId && $can('invoice/index')) {
            foreach (Invoice::find()->where(['client_id' => $clientId, 'status' => 1])->andWhere(['<>', 'invoice_status', 0])->all() as $inv) {
                $add($inv->created_date ?: $inv->invoice_date, 'receipt', 'success', 'Invoice ' . $inv->invoice_no, '₹' . number_format((float) $inv->net_total, 0) . ($inv->title ? ' · ' . $inv->title : ''), Url::to(['/invoice/view', 'id' => $inv->id]));
                foreach ($db->createCommand('SELECT receipt_date, receipt_amount, created_date FROM invoice_receipt WHERE invoice_id = :i AND status = 1', [':i' => $inv->id])->queryAll() as $r) {
                    $add($r['created_date'] ?: $r['receipt_date'], 'indian-rupee-sign', 'success', 'Payment received ₹' . number_format((float) $r['receipt_amount'], 0), 'Against ' . $inv->invoice_no, Url::to(['/invoice/view', 'id' => $inv->id]));
                }
            }
        }
        if ($clientId && $can('review/feedback')) {
            foreach (\backend\models\ReviewSubmission::find()->where(['client_id' => $clientId])->all() as $rv) {
                $low = (int) $rv->rating < Reviews::HAPPY_FROM;
                $add($rv->created_at, 'star', $low ? 'danger' : 'success', (int) $rv->rating . '★ ' . ($low ? 'complaint' : 'review') . ($rv->google_clicked ? ' · posted on Google' : ''),
                    mb_strimwidth((string) $rv->message, 0, 120, '…'), Url::to(['/review/view', 'id' => $rv->id]));
            }
        }
        if ($clientId && $can('mail/index')) {
            foreach (\backend\models\EmailLog::find()->where(['client_id' => $clientId])->orderBy(['id' => SORT_DESC])->limit(20)->all() as $m) {
                $add($m->created_at, $m->status === 'failed' ? 'triangle-exclamation' : 'envelope', $m->status === 'failed' ? 'danger' : ($m->status === 'saved' ? 'warning' : 'neutral'),
                    'Email: ' . $m->subject, $m->getPurposeLabel() . ' · ' . $m->to_email . ($m->status === 'sent' ? '' : ' · ' . ($m->status === 'saved' ? 'not delivered (email not set up)' : 'failed')),
                    Url::to(['/mail/view', 'id' => $m->id]));
            }
        }
        usort($ev, fn($a, $b) => $b['ts'] <=> $a['ts']);
        return array_slice($ev, 0, $limit);
    }

    // ── What needs attention ──────────────────────────────────────────

    /** Next actions across quotations, invoices and leads. Each: [icon, tone, title, detail, url, label]. */
    public static function attention(int $limit = 8): array
    {
        $out   = [];
        $today = date('Y-m-d');
        $can   = fn($r) => UserAccess::checkAccess($r);
        $days  = fn($d) => (int) floor((strtotime($today) - strtotime(substr((string) $d, 0, 10))) / 86400);

        if ($can('client-quotation/view')) {
            $q = fn() => ClientQuotation::find()->with('client')->where(['status' => 1]);
            foreach ($q()->andWhere(['quote_status' => ClientQuotation::QS_ACCEPTED, 'invoice_id' => null])->orderBy(['quote_date' => SORT_ASC])->limit(4)->all() as $m) {
                $out[] = ['file-invoice', 'success', 'Raise the invoice — ' . ($m->client->client_name ?? ''), $m->quote_no . ' accepted · ₹' . number_format((float) ($m->grand_total ?: $m->estimation_cost), 0),
                          Url::to(['/client-quotation/view', 'id' => $m->id]), 'Open quote', 10];
            }
            foreach ($q()->andWhere(['quote_status' => [ClientQuotation::QS_DRAFT, ClientQuotation::QS_SENT]])->andWhere(['between', 'valid_until', $today, date('Y-m-d', strtotime('+3 days'))])->limit(4)->all() as $m) {
                $left = -$days($m->valid_until);
                $out[] = ['hourglass-half', 'warning', 'Quotation expires ' . ($left === 0 ? 'today' : "in $left day" . ($left === 1 ? '' : 's')) . ' — ' . ($m->client->client_name ?? ''),
                          $m->quote_no . ' · extend the validity or follow up', Url::to(['/client-quotation/view', 'id' => $m->id]), 'Open quote', 8];
            }
            foreach ($q()->andWhere(['quote_status' => ClientQuotation::QS_SENT])->andWhere(['<', 'quote_date', date('Y-m-d', strtotime('-7 days'))])->orderBy(['quote_date' => SORT_ASC])->limit(4)->all() as $m) {
                $out[] = ['paper-plane', 'warning', 'No reply for ' . $days($m->quote_date) . ' days — ' . ($m->client->client_name ?? ''),
                          $m->quote_no . ' sent · call the client', Url::to(['/client-quotation/view', 'id' => $m->id]), 'Open quote', 6];
            }
        }
        if ($can('invoice/index')) {
            $rows = Invoice::find()->with('client')->where(['status' => 1, 'invoice_role' => Invoice::ROLE_TAX_INVOICE])->andWhere(['<>', 'invoice_status', 0])
                ->andWhere(['<>', 'payment_status', Invoice::PAYMENT_STATUS_PAID])->orderBy(['invoice_date' => SORT_ASC])->limit(6)->all();
            foreach ($rows as $inv) {
                $bal = $inv->getBalanceAmount();
                if ($bal <= 0) { continue; }
                $age = $days($inv->invoice_date);
                $out[] = ['indian-rupee-sign', $age > 15 ? 'danger' : 'neutral', '₹' . number_format($bal, 0) . ' to collect — ' . ($inv->client->client_name ?? ''),
                          $inv->invoice_no . ($age > 0 ? ' · ' . $age . ' day' . ($age === 1 ? '' : 's') . ' old' : ' · raised today'), Url::to(['/invoice/create-receipt', 'invoice_id' => $inv->id]), 'Record payment', $age > 15 ? 9 : 4];
            }
        }
        if ($can('lead/view')) {
            $q = Lead::find()->where(['status' => Lead::STATUS_ACTIVE, 'priority' => Lead::PRIORITY_HIGH])
                ->andWhere(['not in', 'lead_status', [Lead::LEAD_STATUS_CONVERTED, Lead::LEAD_STATUS_DROPPED]])
                ->andWhere(['or', ['meeting_reported_date' => null], ['<', 'meeting_reported_date', $today . ' 00:00:00']]);
            if (!LeadAccess::canSeeAllLeads()) {
                $q->andWhere(LeadAccess::involvedCondition((int) Yii::$app->user->id));
            }
            foreach ($q->orderBy(['meeting_reported_date' => SORT_ASC])->limit(4)->all() as $l) {
                $out[] = ['fire', 'danger', 'Hot lead with no follow-up planned — ' . $l->client_name,
                          ($l->subject ?: 'Lead #' . $l->id) . ' · plan the next call', Url::to(['/lead-followers/create', 'id' => $l->id]), 'Plan follow-up', 7];
            }
            // Quoted leads still "Open" / "Got requirement" are handled automatically; leads with a site visit but no quote:
            $noQuote = Lead::find()->where(['status' => Lead::STATUS_ACTIVE, 'lead_status' => [Lead::LEAD_STATUS_OPEN, Lead::LEAD_STATUS_GOT_REQUIREMENT]])
                ->andWhere(['<', 'site_visit_date', $today . ' 00:00:00'])->andWhere(['not exists', (new \yii\db\Query())->from('client_quotation q')->where('q.lead_id = lead.id')])
                ->limit(3)->all();
            foreach ($noQuote as $l) {
                $out[] = ['ruler-combined', 'accent', 'Site visit done, no quotation yet — ' . $l->client_name, 'Send the quotation while the client is interested',
                          Url::to(['/lead/create-quotation', 'id' => $l->id]), 'Create quotation', 7];
            }
        }
        if ($can('review/feedback')) {
            foreach (\backend\models\ReviewSubmission::find()->where(['<', 'rating', Reviews::HAPPY_FROM])->andWhere(['status' => 'new'])->orderBy(['created_at' => SORT_ASC])->limit(3)->all() as $rv) {
                $out[] = ['star', 'danger', (int) $rv->rating . '★ complaint — ' . ($rv->customer_name ?: 'customer'), mb_strimwidth((string) $rv->message, 0, 80, '…') . ' · call them back',
                          Url::to(['/review/view', 'id' => $rv->id]), 'Follow up', 9];
            }
        }
        usort($out, fn($a, $b) => $b[6] <=> $a[6]);
        return array_slice($out, 0, $limit);
    }
}
