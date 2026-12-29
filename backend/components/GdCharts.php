<?php

namespace backend\components;

use backend\models\ClientQuotation;
use backend\models\Invoice;
use backend\models\Lead;
use backend\models\Product;
use common\components\UserAccess;
use Yii;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Dashboard charts (Green Divine dashboard). Each chart can be switched off in
 * Company Settings → Dashboard (setting dashboard.chart.<key>, on unless set to "0")
 * and is only built for users who may open the module behind it.
 */
class GdCharts
{
    /** key => [title, what it shows, routes — any one of them gives access] */
    public const CHARTS = [
        'leadTemp'     => ['Leads by temperature', 'Open leads split into New, Cold, Warm and Hot.', ['lead/index', 'lead/my-leads']],
        'projectStage' => ['Projects by stage', 'Converted leads by project stage, from confirmation to closed.', ['lead/projects', 'lead/converted']],
        'payments'     => ['Payments received vs pending', 'Money received and still pending on tax invoices dated in a month range, with paid, partly paid and unpaid counts.', ['invoice/index']],
        'invoiceMonth' => ['Invoices by month', 'Amount invoiced and payments received each month, with a month range.', ['invoice/index']],
        'quoteMonth'   => ['Quotations by month', 'Quotation value or count each month, split into won, open and lost.', ['client-quotation/index']],
        'funnel'       => ['Sales funnel', 'Leads, quotations, won quotations and invoices for the selected period.', ['lead/index', 'lead/my-leads']],
        'ageing'       => ['Receivables ageing', 'Money still to collect, grouped by how old the invoice is.', ['invoice/index']],
        'topClients'   => ['Top clients', 'The five clients billed the most in the selected period.', ['invoice/index']],
        'stock'        => ['Stock status', 'Products in stock, low on stock and out of stock.', ['product/stock']],
    ];

    /** Months the month-wise charts may span at most. */
    private const MAX_MONTHS = 36;

    public static function enabled(string $key): bool
    {
        return Settings::get('dashboard.chart.' . $key) !== '0';
    }

    public static function allowed(string $key): bool
    {
        foreach (self::CHARTS[$key][2] as $route) {
            if (UserAccess::checkAccess($route)) {
                return true;
            }
        }
        return false;
    }

    /** Keys of the charts this user sees on the dashboard, in display order. */
    public static function visible(): array
    {
        return array_values(array_filter(array_keys(self::CHARTS), fn($k) => self::enabled($k) && self::allowed($k)));
    }

    /** Data for every visible chart; $since = first day of the dashboard period (null = all time). */
    public static function all(?string $since): array
    {
        $out = [];
        foreach (self::visible() as $key) {
            $out[$key] = match ($key) {
                'leadTemp'     => self::leadTemp(),
                'projectStage' => self::projectStage(),
                'payments'     => self::payments(...self::range(null, null)),
                'invoiceMonth' => self::invoiceMonth(...self::range(null, null)),
                'quoteMonth'   => self::quoteMonth(...self::range(null, null)),
                'funnel'       => self::funnel($since),
                'ageing'       => self::ageing(),
                'topClients'   => self::topClients($since),
                'stock'        => self::stock(),
            };
        }
        return $out;
    }

    /**
     * Month range from "YYYY-MM" inputs: default the last 12 months; reversed inputs are
     * swapped; longer than MAX_MONTHS is cut from the start. Returns [from, to] as Y-m.
     */
    public static function range(?string $from, ?string $to): array
    {
        $ok = fn($v) => is_string($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v);
        $to   = $ok($to) ? $to : date('Y-m');
        $from = $ok($from) ? $from : date('Y-m', strtotime($to . '-01 -11 months'));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $earliest = date('Y-m', strtotime($to . '-01 -' . (self::MAX_MONTHS - 1) . ' months'));
        if ($from < $earliest) {
            $from = $earliest;
        }
        return [$from, $to];
    }

    /** ['2026-01' => 'Jan 26', …] for the range. */
    private static function months(string $from, string $to): array
    {
        $out = [];
        for ($t = strtotime($from . '-01'); date('Y-m', $t) <= $to; $t = strtotime('+1 month', $t)) {
            $out[date('Y-m', $t)] = date('M y', $t);
        }
        return $out;
    }

    // ── Leads ──────────────────────────────────────────────────────────

    private static function leadScope(): ActiveQuery
    {
        $q = Lead::find()->andWhere(['lead.status' => Lead::STATUS_ACTIVE]);
        if (!LeadAccess::canSeeAllLeads()) {
            $q->andWhere(LeadAccess::involvedCondition((int) Yii::$app->user->id));
        }
        return $q;
    }

    public static function leadTemp(): array
    {
        $rows = self::leadScope()
            ->andWhere(['not in', 'lead.lead_status', [Lead::LEAD_STATUS_CONVERTED, Lead::LEAD_STATUS_DROPPED]])
            ->select(['p' => 'COALESCE(lead.priority, 0)', 'n' => 'COUNT(*)'])->groupBy('p')->asArray()->all();
        $n = array_column($rows, 'n', 'p');
        $items = [];
        foreach (Lead::priorityOptions() as $p => $label) {
            $items[] = ['label' => $label, 'value' => (int) ($n[$p] ?? 0), 'url' => \yii\helpers\Url::to(['/lead/index', 'priority' => $p])];
        }
        return ['items' => $items];
    }

    public static function projectStage(): array
    {
        $rows = self::leadScope()->andWhere(['lead.lead_status' => Lead::LEAD_STATUS_CONVERTED])
            ->select(['s' => 'COALESCE(lead.project_stage, 0)', 'n' => 'COUNT(*)'])->groupBy('s')->asArray()->all();
        $n = array_column($rows, 'n', 's');
        $items = [];
        foreach (Lead::projectStageOptions() as $s => $label) {
            $items[] = ['label' => $label, 'value' => (int) ($n[$s] ?? 0)];
        }
        // Converted before project stages existed, or a stage that is no longer offered.
        $other = array_sum($n) - array_sum(array_column($items, 'value'));
        if ($other > 0) {
            $items[] = ['label' => 'Stage not set', 'value' => (int) $other, 'other' => true];
        }
        return ['items' => $items, 'url' => \yii\helpers\Url::to(['/lead/projects'])];
    }

    /** Leads → quotations → won → invoices for the period; steps the user cannot see are left out. */
    public static function funnel(?string $since): array
    {
        $from  = $since ? $since . ' 00:00:00' : null;
        $steps = [['label' => 'Leads', 'value' => (int) self::leadScope()->andFilterWhere(['>=', 'lead.created_date', $from])->count()]];
        if (UserAccess::checkAccess('client-quotation/index')) {
            $q = fn() => ClientQuotation::find()->where(['status' => 1])->andFilterWhere(['>=', 'quote_date', $from]);
            $steps[] = ['label' => 'Quotations', 'value' => (int) $q()->count()];
            $steps[] = ['label' => 'Won', 'value' => (int) $q()->andWhere(['quote_status' => [ClientQuotation::QS_ACCEPTED, ClientQuotation::QS_INVOICED]])->count()];
        }
        if (UserAccess::checkAccess('invoice/index')) {
            $steps[] = ['label' => 'Invoiced', 'value' => (int) self::taxInvoices()->andFilterWhere(['>=', 'invoice_date', $from])->count()];
        }
        return ['items' => $steps];
    }

    // ── Invoices ───────────────────────────────────────────────────────

    /** Confirmed, not cancelled tax invoices. */
    private static function taxInvoices(): ActiveQuery
    {
        return Invoice::find()->where(['invoice.status' => 1, 'invoice.invoice_role' => Invoice::ROLE_TAX_INVOICE])
            ->andWhere(['<>', 'invoice.invoice_status', 0]);
    }

    public static function invoiceMonth(string $from, string $to): array
    {
        $start = $from . '-01 00:00:00';
        $end   = date('Y-m-t 23:59:59', strtotime($to . '-01'));
        $billed = self::taxInvoices()->andWhere(['between', 'invoice.invoice_date', $start, $end])
            ->select(['m' => "DATE_FORMAT(invoice.invoice_date, '%Y-%m')", 'v' => 'SUM(COALESCE(invoice.net_total, 0))', 'n' => 'COUNT(*)'])
            ->groupBy('m')->asArray()->all();
        $received = (new Query())->from(['r' => 'invoice_receipt'])
            ->innerJoin(['invoice' => Invoice::tableName()], 'invoice.id = r.invoice_id')
            ->where(['r.status' => 1, 'invoice.status' => 1, 'invoice.invoice_role' => Invoice::ROLE_TAX_INVOICE])
            ->andWhere(['<>', 'invoice.invoice_status', 0])
            ->andWhere(['between', 'r.receipt_date', $start, $end])
            ->select(['m' => "DATE_FORMAT(r.receipt_date, '%Y-%m')", 'v' => 'SUM(COALESCE(r.receipt_amount, 0))'])
            ->groupBy('m')->all();
        $b = array_column($billed, null, 'm');
        $r = array_column($received, 'v', 'm');
        $rows = [];
        foreach (self::months($from, $to) as $m => $label) {
            $rows[] = ['month' => $m, 'label' => $label, 'billed' => round((float) ($b[$m]['v'] ?? 0), 2),
                'count' => (int) ($b[$m]['n'] ?? 0), 'received' => round((float) ($r[$m] ?? 0), 2)];
        }
        return ['from' => $from, 'to' => $to, 'rows' => $rows];
    }

    /**
     * Received vs pending on the tax invoices dated in the month range (Y-m, from GdCharts::range()).
     * Received = payments recorded on the invoice; TDS the client deducted counts as settled, not pending.
     */
    public static function payments(string $from, string $to): array
    {
        $start = $from . '-01 00:00:00';
        $end   = date('Y-m-t 23:59:59', strtotime($to . '-01'));
        $net  = 'COALESCE(invoice.net_total, 0)';
        $paid = 'LEAST(COALESCE(invoice.paid_amount, 0), ' . $net . ')';
        $tds  = 'LEAST(COALESCE(invoice.tds_amount, 0), GREATEST(' . $net . ' - ' . $paid . ', 0))';
        $due  = 'GREATEST(' . $net . ' - ' . $paid . ' - ' . $tds . ', 0)';
        $row = self::taxInvoices()->andWhere(['between', 'invoice.invoice_date', $start, $end])->select([
            'billed' => "SUM($net)", 'paid' => "SUM($paid)", 'tds' => "SUM($tds)", 'due' => "SUM($due)", 'n' => 'COUNT(*)',
            'nPaid'    => "SUM($due <= 0)",
            'nPartial' => "SUM($due > 0 AND $paid > 0)",
            'nUnpaid'  => "SUM($due > 0 AND $paid <= 0)",
        ])->asArray()->one() ?: [];
        $url = fn($status) => \yii\helpers\Url::to(['/invoice/index', 'payment_status' => $status]);
        $items = [
            ['label' => 'Received', 'value' => round((float) ($row['paid'] ?? 0), 2), 'status' => 'good'],
            ['label' => 'Pending', 'value' => round((float) ($row['due'] ?? 0), 2), 'status' => 'warning'],
        ];
        if ((float) ($row['tds'] ?? 0) > 0) {
            $items[] = ['label' => 'TDS deducted', 'value' => round((float) $row['tds'], 2), 'other' => true];
        }
        return ['from' => $from, 'to' => $to, 'items' => $items, 'billed' => round((float) ($row['billed'] ?? 0), 2), 'count' => (int) ($row['n'] ?? 0),
            'paid' => (int) ($row['nPaid'] ?? 0), 'partial' => (int) ($row['nPartial'] ?? 0), 'unpaid' => (int) ($row['nUnpaid'] ?? 0),
            'urls' => ['paid' => $url(Invoice::PAYMENT_STATUS_PAID), 'partial' => $url(Invoice::PAYMENT_STATUS_PARTIAL), 'unpaid' => $url(Invoice::PAYMENT_STATUS_UNPAID)]];
    }

    /** Outstanding balance by invoice age (days since the invoice date). */
    public static function ageing(): array
    {
        $due = 'GREATEST(COALESCE(invoice.net_total,0) - COALESCE(invoice.paid_amount,0) - COALESCE(invoice.tds_amount,0), 0)';
        $age = 'DATEDIFF(CURDATE(), invoice.invoice_date)';
        $row = self::taxInvoices()->andWhere("$due > 0")->select([
            'a' => "SUM(CASE WHEN $age <= 30 THEN $due ELSE 0 END)", 'an' => "SUM($age <= 30)",
            'b' => "SUM(CASE WHEN $age BETWEEN 31 AND 60 THEN $due ELSE 0 END)", 'bn' => "SUM($age BETWEEN 31 AND 60)",
            'c' => "SUM(CASE WHEN $age BETWEEN 61 AND 90 THEN $due ELSE 0 END)", 'cn' => "SUM($age BETWEEN 61 AND 90)",
            'd' => "SUM(CASE WHEN $age > 90 THEN $due ELSE 0 END)", 'dn' => "SUM($age > 90)",
        ])->asArray()->one() ?: [];
        $items = [];
        foreach (['a' => '0–30 days', 'b' => '31–60 days', 'c' => '61–90 days', 'd' => 'Over 90 days'] as $k => $label) {
            $items[] = ['label' => $label, 'value' => round((float) ($row[$k] ?? 0), 2), 'count' => (int) ($row[$k . 'n'] ?? 0)];
        }
        return ['items' => $items, 'url' => \yii\helpers\Url::to(['/invoice/index'])];
    }

    public static function topClients(?string $since): array
    {
        $rows = self::taxInvoices()->innerJoin(['c' => 'client'], 'c.id = invoice.client_id')
            ->andFilterWhere(['>=', 'invoice.invoice_date', $since ? $since . ' 00:00:00' : null])
            ->select(['id' => 'c.id', 'name' => 'c.client_name', 'v' => 'SUM(COALESCE(invoice.net_total, 0))', 'n' => 'COUNT(*)'])
            ->groupBy(['c.id', 'c.client_name'])->orderBy(['v' => SORT_DESC])->limit(5)->asArray()->all();
        return ['items' => array_map(fn($r) => ['label' => (string) $r['name'], 'value' => round((float) $r['v'], 2), 'count' => (int) $r['n'],
            'url' => \yii\helpers\Url::to(['/client/view', 'id' => (int) $r['id']])], $rows)];
    }

    // ── Quotations ─────────────────────────────────────────────────────

    public static function quoteMonth(string $from, string $to): array
    {
        $start = $from . '-01 00:00:00';
        $end   = date('Y-m-t 23:59:59', strtotime($to . '-01'));
        $val   = 'COALESCE(grand_total, estimation_cost, 0)';
        $won   = implode(',', [ClientQuotation::QS_ACCEPTED, ClientQuotation::QS_INVOICED]);
        $lost  = ClientQuotation::QS_REJECTED;
        $rows = ClientQuotation::find()->where(['status' => 1])->andWhere(['between', 'quote_date', $start, $end])
            ->select([
                'm'  => "DATE_FORMAT(quote_date, '%Y-%m')",
                'wv' => "SUM(CASE WHEN quote_status IN ($won) THEN $val ELSE 0 END)", 'wn' => "SUM(quote_status IN ($won))",
                'lv' => "SUM(CASE WHEN quote_status = $lost THEN $val ELSE 0 END)",  'ln' => "SUM(quote_status = $lost)",
                'tv' => "SUM($val)", 'tn' => 'COUNT(*)',
            ])->groupBy('m')->asArray()->all();
        $by = array_column($rows, null, 'm');
        $out = [];
        foreach (self::months($from, $to) as $m => $label) {
            $r = $by[$m] ?? [];
            $wv = (float) ($r['wv'] ?? 0); $lv = (float) ($r['lv'] ?? 0);
            $wn = (int) ($r['wn'] ?? 0);   $ln = (int) ($r['ln'] ?? 0);
            $out[] = ['month' => $m, 'label' => $label,
                'wonValue' => round($wv, 2), 'openValue' => round((float) ($r['tv'] ?? 0) - $wv - $lv, 2), 'lostValue' => round($lv, 2),
                'won' => $wn, 'open' => (int) ($r['tn'] ?? 0) - $wn - $ln, 'lost' => $ln];
        }
        return ['from' => $from, 'to' => $to, 'rows' => $out];
    }

    // ── Stock ──────────────────────────────────────────────────────────

    public static function stock(): array
    {
        $row = Product::find()->where(['status' => 1, 'is_active' => 1])->andWhere(['!=', 'item_type', Product::TYPE_SERVICE])
            ->select([
                'out' => 'SUM(COALESCE(stock_qty, 0) <= 0)',
                'low' => 'SUM(COALESCE(stock_qty, 0) > 0 AND min_stock IS NOT NULL AND stock_qty <= min_stock)',
                'n'   => 'COUNT(*)',
            ])->asArray()->one() ?: [];
        $out = (int) ($row['out'] ?? 0); $low = (int) ($row['low'] ?? 0);
        $u = fn($show) => \yii\helpers\Url::to(['/product/stock', 'show' => $show]);
        return ['items' => [
            ['label' => 'In stock', 'value' => (int) ($row['n'] ?? 0) - $out - $low, 'status' => 'good', 'url' => $u(null)],
            ['label' => 'Low stock', 'value' => $low, 'status' => 'warning', 'url' => $u('low')],
            ['label' => 'Out of stock', 'value' => $out, 'status' => 'critical', 'url' => $u('out')],
        ]];
    }
}
