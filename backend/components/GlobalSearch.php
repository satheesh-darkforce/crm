<?php

namespace backend\components;

use backend\models\ClientModel;
use backend\models\ClientQuotation;
use backend\models\Invoice;
use backend\models\Lead;
use backend\models\Product;
use common\components\UserAccess;
use yii\helpers\Url;

/**
 * Top-bar search across the CRM: leads, clients, quotations, invoices and products.
 * Matches names, phone numbers (any 4+ digits), quote / invoice numbers and product codes.
 * Each group is shown only when the user may open that module; leads follow lead access.
 */
class GlobalSearch
{
    private const PER_GROUP = 5;

    /** @return array<int, array{group:string, icon:string, items:array<int, array{title:string, sub:string, url:string}>}> */
    public static function run(string $q): array
    {
        $q = trim(mb_substr($q, 0, 60));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $digits = preg_replace('/\D/', '', $q);
        $phone  = strlen($digits) >= 4 ? $digits : null;
        $out    = [];
        $can    = fn(string $r) => UserAccess::checkAccess($r);
        $money  = fn($v) => '₹' . number_format((float) $v, 0);

        if ($can('lead/view')) {
            $cond = ['or', ['like', 'client_name', $q], ['like', 'company_name', $q], ['like', 'email', $q], ['like', 'subject', $q]];
            if ($phone) {
                $cond[] = ['like', new \yii\db\Expression("REPLACE(REPLACE(contact_no, ' ', ''), '-', '')"), $phone];
            }
            $lq = Lead::find()->where(['<>', 'status', 0])->andWhere($cond);
            if (!LeadAccess::canSeeAllLeads()) {
                $lq->andWhere(LeadAccess::involvedCondition((int) \Yii::$app->user->id));
            }
            $items = array_map(fn(Lead $l) => ['title' => $l->client_name, 'sub' => trim($l->getLeadStatusLabel() . ($l->contact_no ? ' · ' . $l->contact_no : '') . ($l->subject ? ' · ' . $l->subject : '')),
                'url' => Url::to(['/lead/view', 'id' => $l->id])], $lq->orderBy(['id' => SORT_DESC])->limit(self::PER_GROUP)->all());
            if ($items) { $out[] = ['group' => 'Leads', 'icon' => 'bolt', 'items' => $items]; }
        }
        if ($can('client/view')) {
            $cond = ['or', ['like', 'client_name', $q], ['like', 'company_name', $q], ['like', 'email_id', $q], ['like', 'gst_no', $q]];
            if ($phone) {
                $cond[] = ['like', 'phone', $phone];
            }
            $cq = ClientModel::find()->where(['status' => 1])->andWhere($cond);
            $items = array_map(fn(ClientModel $c) => ['title' => $c->client_name, 'sub' => trim(($c->company_name !== $c->client_name ? $c->company_name . ' · ' : '') . $c->phone, ' ·'),
                'url' => Url::to(['/client/view', 'id' => $c->id])], $cq->orderBy(['id' => SORT_DESC])->limit(self::PER_GROUP)->all());
            if ($items) { $out[] = ['group' => 'Clients', 'icon' => 'user', 'items' => $items]; }
        }
        if ($can('client-quotation/view')) {
            $qq = ClientQuotation::find()->alias('q')->joinWith('client c')->where(['q.status' => [1, 2]])
                ->andWhere(['or', ['like', 'q.quote_no', $q], ['like', 'q.project_name', $q], ['like', 'c.client_name', $q]]);
            $items = array_map(function (ClientQuotation $m) use ($money) {
                [$pill] = $m->getQuoteStatusPill();
                return ['title' => $m->quote_no . ' — ' . ($m->client->client_name ?? ''), 'sub' => trim($pill . ' · ' . $money($m->grand_total ?: $m->estimation_cost) . ($m->project_name ? ' · ' . $m->project_name : '')),
                    'url' => Url::to(['/client-quotation/view', 'id' => $m->id])];
            }, $qq->orderBy(['q.id' => SORT_DESC])->limit(self::PER_GROUP)->all());
            if ($items) { $out[] = ['group' => 'Quotations', 'icon' => 'file-signature', 'items' => $items]; }
        }
        if ($can('invoice/index')) {
            $iq = Invoice::find()->alias('i')->joinWith('client c')->where(['i.status' => 1])
                ->andWhere(['or', ['like', 'i.invoice_no', $q], ['like', 'i.title', $q], ['like', 'c.client_name', $q]]);
            $items = array_map(fn(Invoice $i) => ['title' => $i->invoice_no . ' — ' . ($i->client->client_name ?? ''),
                'sub' => $money($i->net_total) . ' · ' . ((int) $i->payment_status === 2 ? 'Paid' : ((int) $i->payment_status === 1 ? 'Part paid' : 'Unpaid')) . ((int) $i->invoice_status === 0 ? ' · Cancelled' : ''),
                'url' => Url::to(['/invoice/view', 'id' => $i->id])], $iq->orderBy(['i.id' => SORT_DESC])->limit(self::PER_GROUP)->all());
            if ($items) { $out[] = ['group' => 'Invoices', 'icon' => 'receipt', 'items' => $items]; }
        }
        if ($can('product/view') || $can('product/index')) {
            $pq = Product::find()->where(['status' => 1])->andWhere(['or', ['like', 'item_name', $q], ['like', 'product_code', $q], ['like', 'hsn_code', $q]]);
            $items = array_map(fn(Product $p) => ['title' => $p->item_name, 'sub' => trim($p->product_code . ' · ' . ($p->sale_price !== null ? $money($p->sale_price) . ' / ' . $p->units : 'Price on request')),
                'url' => Url::to(['/product/view', 'id' => $p->id])], $pq->orderBy(['item_name' => SORT_ASC])->limit(self::PER_GROUP)->all());
            if ($items) { $out[] = ['group' => 'Products', 'icon' => 'boxes-stacked', 'items' => $items]; }
        }
        return $out;
    }
}
