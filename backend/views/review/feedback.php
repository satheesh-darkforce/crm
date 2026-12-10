<?php
/**
 * All reviews & complaints with filters (ReviewHub feedback.php list).
 *
 * @var \yii\web\View $this
 * @var array $f
 * @var \yii\data\ActiveDataProvider $provider
 * @var array $services
 * @var array $pages
 */

use backend\components\Reviews;
use common\components\UserAccess;
use kartik\date\DatePicker;
use kartik\select2\Select2;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Feedback';
$rows  = $provider->getModels();
$count = $provider->getTotalCount();
$pag   = $provider->getPagination();
$s2 = fn(string $ph, bool $search = false) => ['size' => Select2::SMALL, 'options' => ['placeholder' => $ph],
    'pluginOptions' => ['allowClear' => true, 'width' => '100%', 'minimumResultsForSearch' => $search ? 6 : -1]];
$dp = fn() => ['type' => DatePicker::TYPE_INPUT, 'options' => ['class' => 'form-control form-control-sm', 'placeholder' => 'YYYY-MM-DD', 'autocomplete' => 'off'],
    'pluginOptions' => ['autoclose' => true, 'format' => 'yyyy-mm-dd', 'todayHighlight' => true]];
$ratings = ['low' => '1–3 stars (complaints)', 'high' => '4–5 stars', '5' => '5 stars', '4' => '4 stars', '3' => '3 stars', '2' => '2 stars', '1' => '1 star'];
$statuses = ['open' => 'Open (not resolved)'] + Reviews::STATUSES;
$exportQ = array_filter(['rating' => $f['rating'], 'status' => $f['status'], 'service' => $f['service'], 'page_id' => $f['page'], 'source' => $f['source'],
    'from' => $f['from'], 'to' => $f['to'], 'q' => $f['q'], 'client_id' => $f['client']], fn($v) => $v !== '');
?>
<div class="ui-page review-feedback">
    <div class="ui-head">
        <div>
            <h1>Feedback</h1>
            <div class="ui-sub"><?= number_format($count) ?> result<?= $count === 1 ? '' : 's' ?></div>
        </div>
        <div class="ui-actions">
            <?php if (UserAccess::checkAccess('review/export')): ?>
                <?= Html::a('<i class="fas fa-file-csv me-1"></i>Export CSV', ['export'] + $exportQ, ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false, 'data-pjax' => 0]) ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="get" action="<?= Url::to(['feedback']) ?>" class="row g-2 align-items-end">
                <div class="col-lg-2 col-md-4"><label class="form-label">Rating</label><?= Select2::widget(['name' => 'rating', 'value' => $f['rating'], 'data' => $ratings] + $s2('All ratings')) ?></div>
                <div class="col-lg-2 col-md-4"><label class="form-label">Status</label><?= Select2::widget(['name' => 'status', 'value' => $f['status'], 'data' => $statuses] + $s2('Any status')) ?></div>
                <div class="col-lg-2 col-md-4"><label class="form-label">Service</label><?= Select2::widget(['name' => 'service', 'value' => $f['service'], 'data' => $services] + $s2('All services', true)) ?></div>
                <?php if (count($pages) > 1): ?>
                <div class="col-lg-2 col-md-4"><label class="form-label">Review page</label><?= Select2::widget(['name' => 'page_id', 'value' => $f['page'], 'data' => $pages] + $s2('All pages', true)) ?></div>
                <?php endif; ?>
                <div class="col-lg-2 col-md-4"><label class="form-label">From</label><?= DatePicker::widget(['name' => 'from', 'value' => $f['from']] + $dp()) ?></div>
                <div class="col-lg-2 col-md-4"><label class="form-label">To</label><?= DatePicker::widget(['name' => 'to', 'value' => $f['to']] + $dp()) ?></div>
                <div class="col-lg-3 col-md-6"><label class="form-label">Search</label><input name="q" value="<?= Html::encode($f['q']) ?>" class="form-control form-control-sm" placeholder="Name, phone, project, message"></div>
                <?php if ($f['source'] !== ''): ?><input type="hidden" name="source" value="<?= Html::encode($f['source']) ?>"><?php endif; ?>
                <?php if ($f['client'] !== ''): ?><input type="hidden" name="client_id" value="<?= Html::encode($f['client']) ?>"><?php endif; ?>
                <div class="col-auto d-flex gap-2">
                    <button class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i>Filter</button>
                    <?= Html::a('Clear', ['feedback'], ['class' => 'btn btn-outline-secondary btn-sm']) ?>
                </div>
            </form>
        </div>
    </div>

    <div class="card" data-ajax-list>
        <?php if ($rows): ?>
        <div class="table-responsive">
            <table class="table ui-table stack mb-0">
                <thead><tr><th>Date</th><th>Rating</th><th>Customer</th><th>Service</th><th>Message</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): $link = Url::to(['view', 'id' => $r->id]); ?>
                    <tr>
                        <td class="nowrap" data-label="Date"><a href="<?= $link ?>" class="text-reset text-decoration-none"><?= date('d M Y', strtotime($r->created_at)) ?></a>
                            <?php if ($r->branch): ?><div class="small text-muted"><?= Html::encode($r->branch) ?></div><?php endif; ?></td>
                        <td class="nowrap" data-label="Rating"><?= Reviews::starsHtml((int) $r->rating) ?></td>
                        <td data-label="Customer"><?= Html::encode($r->customer_name ?: '–') ?>
                            <?php if ($r->customer_phone): ?><div class="small text-muted"><?= Html::encode($r->customer_phone) ?></div><?php endif; ?>
                            <?php if ($r->client): ?><div class="small"><i class="fas fa-user me-1 text-primary"></i><?= Html::encode($r->client->client_name) ?></div><?php endif; ?></td>
                        <td class="small" data-label="Service"><?= Html::encode(str_replace("\n", ', ', (string) $r->services) ?: '–') ?></td>
                        <td data-label="Message"><a href="<?= $link ?>" class="text-reset text-decoration-none"><?= Html::encode(mb_strimwidth((string) $r->message, 0, 110, '…') ?: '(no message)') ?></a></td>
                        <td data-label="Status"><span class="ui-pill tone-<?= Reviews::STATUS_TONES[$r->status] ?? 'neutral' ?>"><?= Html::encode($r->getStatusLabel()) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->render('@backend/views/_ui/_pager', ['pagination' => $pag, 'total' => $count, 'count' => count($rows), 'noun' => 'reviews']) ?>
        <?php else: ?>
            <div class="gd-empty"><i class="fas fa-comment-slash"></i>No feedback matches these filters yet. Share the review link or QR code with customers to start collecting it.</div>
        <?php endif; ?>
    </div>
</div>
