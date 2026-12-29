<?php
/**
 * Payments — every payment received against invoices (sidebar menu "Payments").
 * Filters and export: InvoiceController::paymentsQuery() / actionPaymentsExport().
 *
 * @var \yii\web\View                $this
 * @var \yii\data\ActiveDataProvider $dataProvider
 * @var \backend\models\ClientModel[] $clients
 * @var array                         $totals  amount, count, invoices, clients, byMode [[label, amount]]
 */

use backend\controllers\InvoiceController;
use backend\models\Invoice;
use backend\models\InvoiceReceipt;
use common\components\UserAccess;
use yii\bootstrap5\Html;
use yii\helpers\ArrayHelper;

$this->title = 'Payments';

$rows       = $dataProvider->getModels();
$pagination = $dataProvider->getPagination();
$total      = $dataProvider->getTotalCount();
$offset     = $pagination ? $pagination->getOffset() : 0;
$q          = Yii::$app->request->get();
$filterKeys = InvoiceController::PAYMENT_FILTERS;
$hasFilter  = (bool)array_filter(array_intersect_key($q, array_flip($filterKeys)), fn($v) => $v !== '' && $v !== null);
$money      = fn($v) => \backend\components\Money::inr($v);
$canView    = UserAccess::checkAccess('invoice/view');
$canRec     = UserAccess::checkAccess('invoice/receipts');

$actions = Html::a('<i class="fas fa-file-excel me-1"></i>Export', array_merge(['payments-export'], array_intersect_key($q, array_flip($filterKeys))), [
    'class' => 'btn btn-outline-success btn-sm', 'encode' => false, 'data-pjax' => 0,
    'title' => $hasFilter ? 'Export these payments to Excel' : 'Export every payment to Excel',
]);
$topMode = $totals['byMode'][0] ?? null;
?>
<div class="ui-page invoice-payments">
    <?= $this->render('@backend/views/_ui/_head', [
        'title'     => 'Payments received',
        'sub'       => number_format($total) . ' payment' . ($total == 1 ? '' : 's'),
        'meta'      => '<span class="ui-total">Received <strong>' . $money($totals['amount']) . '</strong></span>',
        'actions'   => $actions,
        'route'     => 'payments',
        'countKeys' => $filterKeys,
        'filters'   => [
            ['type' => 'select', 'name' => 'client_id', 'label' => 'Client', 'data' => ArrayHelper::map($clients, 'id', fn($c) => $c->company_name ?: $c->client_name), 'placeholder' => 'All clients', 'col' => 'col-lg-3 col-md-6'],
            ['type' => 'text', 'name' => 'invoice_no', 'label' => 'Invoice no.', 'placeholder' => 'e.g. GD/26-27/012', 'col' => 'col-lg-2 col-md-6'],
            ['type' => 'dropdown', 'name' => 'payment_mode', 'label' => 'Payment mode', 'data' => InvoiceReceipt::modeOptions(), 'col' => 'col-lg-2 col-md-4 col-6'],
            ['type' => 'dropdown', 'name' => 'doc', 'label' => 'Document', 'data' => ['tax' => 'Tax invoice', 'proforma' => 'Proforma'], 'col' => 'col-lg-2 col-md-4 col-6'],
            ['type' => 'date', 'name' => 'from_date', 'label' => 'Paid from', 'col' => 'col-lg-2 col-md-4 col-6'],
            ['type' => 'date', 'name' => 'to_date', 'label' => 'Paid to', 'col' => 'col-lg-2 col-md-4 col-6'],
        ],
    ]) ?>

    <?php if ($rows): ?>
    <div class="ui-tiles">
        <div class="ui-tile is-accent"><div class="t-label">Received</div><div class="t-value num"><?= $money($totals['amount']) ?></div><div class="t-sub"><?= $hasFilter ? 'For this search' : 'All time' ?></div></div>
        <div class="ui-tile"><div class="t-label">Payments</div><div class="t-value num"><?= number_format($totals['count']) ?></div><div class="t-sub">Average <?= $money($totals['count'] ? $totals['amount'] / $totals['count'] : 0) ?></div></div>
        <div class="ui-tile"><div class="t-label">Invoices paid against</div><div class="t-value num"><?= number_format($totals['invoices']) ?></div><div class="t-sub"><?= number_format($totals['clients']) ?> client<?= $totals['clients'] == 1 ? '' : 's' ?></div></div>
        <div class="ui-tile"><div class="t-label">Mostly by</div><div class="t-value"><?= Html::encode($topMode[0] ?? '—') ?></div><div class="t-sub"><?= $topMode ? $money($topMode[1]) : '' ?></div></div>
    </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table list-table ui-table stack mb-0">
                <thead class="table-light">
                <tr>
                    <th style="width:40px">#</th>
                    <th>Date</th>
                    <th>Client</th>
                    <th>Invoice</th>
                    <th>Receipt no.</th>
                    <th>Mode</th>
                    <th>Reference</th>
                    <th class="text-end">Amount received</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr class="ui-empty-row"><td colspan="8" class="ui-empty-cell">
                        <?= $this->render('@backend/views/_ui/_empty', $hasFilter
                            ? ['icon' => 'search', 'title' => 'No payments match your search', 'text' => 'Try a wider date range or fewer filters.',
                               'action' => Html::a('Clear search', ['payments'], ['class' => 'btn btn-outline-secondary btn-sm'])]
                            : ['icon' => 'indian-rupee-sign', 'title' => 'No payments yet', 'text' => 'Payments you record on invoices (Add receipt) appear here.']) ?>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $i => $p): /** @var InvoiceReceipt $p */
                    $inv     = $p->invoice;
                    $cl      = $inv->client ?? null;
                    $company = trim((string)($cl->company_name ?? ''));
                    $person  = trim((string)($cl->client_name ?? ''));
                    $isPro   = (int)($inv->invoice_role ?? 0) === Invoice::ROLE_PROFORMA;
                    $ref     = InvoiceController::paymentReference($p);
                ?>
                <tr>
                    <td class="text-muted" data-label="#"><?= $offset + $i + 1 ?></td>
                    <td data-label="Date" class="text-nowrap"><?= $p->receipt_date ? date('d M Y', strtotime($p->receipt_date)) : '—' ?></td>
                    <td data-label="Client">
                        <?php if ($cl): ?>
                            <?= Html::a(Html::encode($company ?: $person), ['/client/view', 'id' => $cl->id], ['class' => 'fw-medium text-reset']) ?>
                            <?php if ($company !== '' && $person !== '' && $person !== $company): ?><div class="small text-muted"><?= Html::encode($person) ?></div><?php endif; ?>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td data-label="Invoice">
                        <?php $no = $inv->invoice_no ?: '#' . $p->invoice_id; ?>
                        <?= $canView ? Html::a(Html::encode($no), ['view', 'id' => $p->invoice_id], ['class' => 'mono', 'target' => '_blank', 'rel' => 'noopener']) : '<span class="mono">' . Html::encode($no) . '</span>' ?>
                        <div class="small text-muted"><?= $isPro ? 'Proforma' : 'Tax invoice' ?><?= $inv && (int)$inv->invoice_status === 0 ? ' · <span class="text-danger">Cancelled</span>' : '' ?></div>
                    </td>
                    <td data-label="Receipt no." class="mono small">
                        <?= $canRec ? Html::a(Html::encode($p->receipt_no ?: '—'), ['receipts', 'id' => $p->invoice_id], ['class' => 'text-reset', 'title' => 'All payments on this invoice']) : Html::encode($p->receipt_no ?: '—') ?>
                    </td>
                    <td data-label="Mode"><span class="ui-pill plain"><?= Html::encode(InvoiceReceipt::modeLabel((int)$p->payment_mode)) ?></span></td>
                    <td data-label="Reference" class="small"><?= $ref !== '' ? Html::encode($ref) : '<span class="text-muted">—</span>' ?></td>
                    <td data-label="Amount received" class="text-end num fw-semibold"><?= $money($p->receipt_amount) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if ($rows): ?>
                <tfoot>
                <tr class="fw-semibold">
                    <td colspan="7" class="text-end">Total<?= $total > count($rows) ? ' (all ' . number_format($total) . ' payments)' : '' ?></td>
                    <td class="text-end num"><?= $money($totals['amount']) ?></td>
                </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
        <?= $this->render('@backend/views/_ui/_pager', ['pagination' => $pagination, 'total' => $total, 'count' => count($rows), 'noun' => 'payments']) ?>
    </div>
</div>
