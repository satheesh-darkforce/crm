<?php
/**
 * Mail history — every email sent from the CRM.
 *
 * @var \yii\web\View $this
 * @var \yii\data\ActiveDataProvider $provider
 * @var array $f
 */

use backend\models\EmailLog;
use kartik\date\DatePicker;
use kartik\select2\Select2;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Mail history';
$rows = $provider->getModels();
$count = $provider->getTotalCount();
$s2 = fn(string $ph) => ['size' => Select2::SMALL, 'options' => ['placeholder' => $ph], 'pluginOptions' => ['allowClear' => true, 'width' => '100%', 'minimumResultsForSearch' => -1]];
$dp = fn() => ['type' => DatePicker::TYPE_INPUT, 'options' => ['class' => 'form-control form-control-sm', 'placeholder' => 'YYYY-MM-DD', 'autocomplete' => 'off'],
    'pluginOptions' => ['autoclose' => true, 'format' => 'yyyy-mm-dd', 'todayHighlight' => true]];
$docLink = function (EmailLog $m): string {
    if (!$m->related_id) { return '–'; }
    return match ($m->related_type) {
        'invoice'   => Html::a('<i class="fas fa-receipt me-1"></i>Invoice', ['/invoice/view', 'id' => $m->related_id], ['encode' => false]),
        'quotation' => Html::a('<i class="fas fa-file-signature me-1"></i>Quotation', ['/client-quotation/view', 'id' => $m->related_id], ['encode' => false]),
        'client'    => Html::a('<i class="fas fa-user me-1"></i>Client', ['/client/view', 'id' => $m->related_id], ['encode' => false]),
        default     => '–',
    };
};
?>
<div class="ui-page mail-history">
    <div class="ui-head">
        <div>
            <h1>Mail history</h1>
            <div class="ui-sub"><?= number_format($count) ?> email<?= $count === 1 ? '' : 's' ?> — invoices, quotations, reminders and follow-ups</div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="get" action="<?= Url::to(['index']) ?>" class="row g-2 align-items-end">
                <div class="col-lg-3 col-md-6"><label class="form-label">Search</label><input name="q" value="<?= Html::encode($f['q']) ?>" class="form-control form-control-sm" placeholder="Email address or subject"></div>
                <div class="col-lg-2 col-md-3"><label class="form-label">Document</label><?= Select2::widget(['name' => 'type', 'value' => $f['type'], 'data' => ['invoice' => 'Invoices', 'quotation' => 'Quotations', 'client' => 'Clients']] + $s2('All')) ?></div>
                <div class="col-lg-2 col-md-3"><label class="form-label">Kind</label><?= Select2::widget(['name' => 'purpose', 'value' => $f['purpose'], 'data' => EmailLog::PURPOSES] + $s2('All')) ?></div>
                <div class="col-lg-2 col-md-3"><label class="form-label">Status</label><?= Select2::widget(['name' => 'status', 'value' => $f['status'], 'data' => array_map(fn($s) => $s[0], EmailLog::STATUSES)] + $s2('Any')) ?></div>
                <div class="col-lg-1 col-md-3"><label class="form-label">From</label><?= DatePicker::widget(['name' => 'from', 'value' => $f['from']] + $dp()) ?></div>
                <div class="col-lg-1 col-md-3"><label class="form-label">To</label><?= DatePicker::widget(['name' => 'to', 'value' => $f['to']] + $dp()) ?></div>
                <?php if ($f['client'] !== ''): ?><input type="hidden" name="client_id" value="<?= Html::encode($f['client']) ?>"><?php endif; ?>
                <div class="col-auto d-flex gap-2"><button class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i>Filter</button><?= Html::a('Clear', ['index'], ['class' => 'btn btn-outline-secondary btn-sm']) ?></div>
            </form>
        </div>
    </div>

    <div class="card" data-ajax-list>
        <?php if ($rows): ?>
        <div class="table-responsive">
            <table class="table ui-table stack mb-0">
                <thead><tr><th>Date</th><th>To</th><th>Subject</th><th>For</th><th>Sent by</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $m): [$st, $tone] = $m->getStatusPill(); ?>
                    <tr>
                        <td class="nowrap small" data-label="Date"><?= date('d M Y', strtotime($m->created_at)) ?><div class="text-muted"><?= date('h:i a', strtotime($m->created_at)) ?></div></td>
                        <td class="small" data-label="To"><?= Html::encode($m->to_email) ?><?= $m->client ? '<div class="text-muted">' . Html::encode($m->client->client_name) . '</div>' : '' ?></td>
                        <td data-label="Subject"><?= Html::a(Html::encode($m->subject), ['view', 'id' => $m->id], ['class' => 'text-reset fw-medium text-decoration-none']) ?>
                            <div class="small text-muted"><?= Html::encode($m->getPurposeLabel()) ?><?= $m->attachmentList() ? ' · <i class="fas fa-paperclip"></i> ' . count($m->attachmentList()) : '' ?></div></td>
                        <td class="small nowrap" data-label="For"><?= $docLink($m) ?></td>
                        <td class="small" data-label="Sent by"><?= Html::encode($m->sender->username ?? '–') ?></td>
                        <td data-label="Status"><span class="ui-pill tone-<?= $tone ?>" <?= $m->error ? 'title="' . Html::encode($m->error) . '"' : '' ?>><?= Html::encode($m->status === 'saved' ? 'Saved only' : $st) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->render('@backend/views/_ui/_pager', ['pagination' => $provider->getPagination(), 'total' => $count, 'count' => count($rows), 'noun' => 'emails']) ?>
        <?php else: ?>
            <div class="gd-empty"><i class="fas fa-envelope-open"></i>No emails yet. Use “Email” on an invoice or quotation to send one.</div>
        <?php endif; ?>
    </div>
</div>
