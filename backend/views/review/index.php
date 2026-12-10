<?php
/**
 * Reviews overview (ReviewHub index.php).
 *
 * @var \yii\web\View $this
 * @var array $periods
 * @var string $period
 * @var int|null $pageId
 * @var array $pages      id => name
 * @var int $total
 * @var float $avg
 * @var float $happy
 * @var int $google
 * @var array $dist       1..5 => count
 * @var array $bySvc      service => [n, sum]
 * @var array $topics     topic => count
 * @var array $chart
 * @var int $open
 * @var \backend\models\ReviewSubmission[] $latestLow
 */

use backend\components\Reviews;
use common\components\UserAccess;
use kartik\select2\Select2;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$this->title = 'Reviews';
$can = fn($r) => UserAccess::checkAccess($r);
$this->registerJsFile('https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js', ['position' => \yii\web\View::POS_END]);
$this->registerJs('window.RV_TREND = ' . Json::htmlEncode($chart) . ';', \yii\web\View::POS_HEAD);
$this->registerJsFile('@web/js/review-admin.js?v=' . (@filemtime(Yii::getAlias('@webroot/js/review-admin.js')) ?: 1), ['position' => \yii\web\View::POS_END]);
?>
<div class="ui-page review-overview">
    <div class="ui-head">
        <div>
            <h1>Reviews</h1>
            <div class="ui-sub">Ratings and complaints from your review page and QR codes</div>
        </div>
        <div class="ui-actions">
            <form method="get" class="d-flex gap-2 align-items-center" id="rv-period">
                <?php if (count($pages) > 1): ?>
                <div style="min-width:180px"><?= Select2::widget(['name' => 'page_id', 'value' => $pageId, 'data' => $pages, 'size' => Select2::SMALL,
                    'options' => ['placeholder' => 'All review pages', 'onchange' => 'this.form.submit()'], 'pluginOptions' => ['allowClear' => true, 'width' => '100%']]) ?></div>
                <?php endif; ?>
                <div style="min-width:160px"><?= Select2::widget(['name' => 'p', 'value' => $period, 'data' => $periods, 'size' => Select2::SMALL,
                    'options' => ['onchange' => 'this.form.submit()'], 'pluginOptions' => ['width' => '100%', 'minimumResultsForSearch' => -1]]) ?></div>
            </form>
            <?php if ($can('review/pages')): ?><?= Html::a('<i class="fas fa-qrcode me-1"></i>Review link &amp; QR', ['pages'], ['class' => 'btn btn-primary btn-sm', 'encode' => false]) ?><?php endif; ?>
        </div>
    </div>

    <div class="gd-stats">
        <div class="gd-stat"><span class="gd-stat-ic ic-violet"><i class="fas fa-comments"></i></span><span class="gd-stat-body"><span class="gd-stat-val"><?= number_format($total) ?></span><span class="gd-stat-lbl">Reviews</span></span></div>
        <div class="gd-stat"><span class="gd-stat-ic ic-amber"><i class="fas fa-star"></i></span><span class="gd-stat-body"><span class="gd-stat-val"><?= $total ? number_format($avg, 1) : '–' ?> <small>/ 5</small></span><span class="gd-stat-lbl">Average rating</span></span></div>
        <div class="gd-stat"><span class="gd-stat-ic ic-green"><i class="fas fa-face-smile"></i></span><span class="gd-stat-body"><span class="gd-stat-val"><?= $total ? round($happy) . '%' : '–' ?></span><span class="gd-stat-lbl">Happy (4–5 stars)</span></span></div>
        <div class="gd-stat"><span class="gd-stat-ic ic-blue"><i class="fab fa-google"></i></span><span class="gd-stat-body"><span class="gd-stat-val"><?= number_format($google) ?></span><span class="gd-stat-lbl">Sent to Google</span></span></div>
        <a class="gd-stat" href="<?= Url::to(['feedback', 'rating' => 'low', 'status' => 'open', 'page_id' => $pageId]) ?>">
            <span class="gd-stat-ic <?= $open ? 'ic-red' : 'ic-teal' ?>"><i class="fas fa-triangle-exclamation"></i></span>
            <span class="gd-stat-body"><span class="gd-stat-val <?= $open ? 'text-danger' : '' ?>"><?= number_format($open) ?></span><span class="gd-stat-lbl">Open complaints · view →</span></span>
        </a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header ui-section">Monthly reviews</div>
                <div class="card-body">
                    <p class="small text-muted mb-2">Bars: reviews per month, split into 4–5 and 1–3 stars. Line: average rating.</p>
                    <div style="position:relative;height:260px"><canvas id="rv-trend" aria-label="Monthly reviews chart"></canvas></div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header ui-section">Rating breakdown</div>
                <div class="card-body">
                    <?php for ($s = 5; $s >= 1; $s--): $pct = $total ? $dist[$s] / $total * 100 : 0; ?>
                        <div class="gd-bar">
                            <div class="gd-bar-head"><span><?= $s ?> <i class="fas fa-star text-warning"></i></span><b><?= $dist[$s] ?></b></div>
                            <div class="gd-bar-track"><span class="<?= $s < Reviews::HAPPY_FROM ? 'rv-low' : '' ?>" style="width:<?= round($pct, 1) ?>%"></span></div>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header ui-section">By service</div>
                <?php if ($bySvc): ?>
                <div class="table-responsive"><table class="table ui-table mb-0">
                    <thead><tr><th>Service</th><th class="text-end">Reviews</th><th class="text-end">Avg rating</th></tr></thead>
                    <tbody>
                    <?php foreach ($bySvc as $name => $d): ?>
                        <tr><td><?= Html::encode($name) ?></td><td class="text-end"><?= $d['n'] ?></td><td class="text-end"><?= number_format($d['sum'] / $d['n'], 1) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <?php else: ?><div class="gd-empty"><i class="fas fa-layer-group"></i>No service data in this period yet.</div><?php endif; ?>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header ui-section">Topics customers mention</div>
                <div class="card-body">
                <?php if ($topics): $max = max($topics); ?>
                    <?php foreach (array_slice($topics, 0, 8, true) as $t => $n): ?>
                        <div class="gd-bar"><div class="gd-bar-head"><span><?= Html::encode($t) ?></span><b><?= $n ?></b></div>
                            <div class="gd-bar-track"><span style="width:<?= round($n / $max * 100) ?>%"></span></div></div>
                    <?php endforeach; ?>
                <?php else: ?><div class="gd-empty"><i class="fas fa-tags"></i>Topics appear here once happy customers tap them on the review page.</div><?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="fas fa-bell text-warning me-2"></i>Complaints waiting for follow-up</span>
            <?= Html::a('All feedback <i class="fas fa-arrow-right ms-1"></i>', ['feedback'], ['class' => 'small', 'encode' => false]) ?>
        </div>
        <?php if ($latestLow): ?>
        <ul class="gd-list">
            <?php foreach ($latestLow as $r): ?>
            <li>
                <span class="gd-av gd-tone-danger"><?= (int) $r->rating ?>★</span>
                <span class="gd-li-main">
                    <?= Html::a(Html::encode(($r->customer_name ?: 'No name') . ($r->client ? ' · ' . $r->client->client_name : '')), ['view', 'id' => $r->id], ['class' => 'gd-li-title']) ?>
                    <span class="gd-li-sub"><?= Html::encode(mb_strimwidth((string) $r->message, 0, 140, '…')) ?></span>
                </span>
                <span class="gd-li-side"><span class="ui-pill tone-<?= Reviews::STATUS_TONES[$r->status] ?? 'neutral' ?>"><?= Html::encode($r->getStatusLabel()) ?></span>
                    <time class="small text-muted"><?= date('d M, h:i a', strtotime($r->created_at)) ?></time></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php else: ?><div class="gd-empty"><i class="fas fa-mug-hot"></i>Nothing waiting. Every low rating has been handled.</div><?php endif; ?>
    </div>
</div>
