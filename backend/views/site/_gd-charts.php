<?php
/**
 * Dashboard charts (switch each on or off in Company Settings → Dashboard).
 * Drawn by js/gd-charts.js with Chart.js; data in window.GD_CHARTS.
 *
 * @var yii\web\View $this
 * @var array        $charts key => data, from GdCharts::all()
 * @var string       $when   "last 1 month" etc. (dashboard period)
 */

use backend\components\GdCharts;
use yii\bootstrap5\Html;
use yii\helpers\Json;
use yii\helpers\Url;

if (!$charts) {
    return;
}
$this->registerCssFile('@web/css/gd-charts.css?v=' . (@filemtime(Yii::getAlias('@webroot/css/gd-charts.css')) ?: 1));
$this->registerJsFile('https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js', ['position' => \yii\web\View::POS_END]);
$this->registerJsFile('@web/js/gd-charts.js?v=' . (@filemtime(Yii::getAlias('@webroot/js/gd-charts.js')) ?: 1), ['position' => \yii\web\View::POS_END]);
$this->registerJs('window.GD_CHARTS = ' . Json::htmlEncode(['data' => $charts, 'url' => Url::to(['/site/index'])]) . ';', \yii\web\View::POS_HEAD);

$icons = ['leadTemp' => 'fa-temperature-half', 'projectStage' => 'fa-diagram-project', 'invoiceMonth' => 'fa-receipt',
    'quoteMonth' => 'fa-file-signature', 'payments' => 'fa-indian-rupee-sign', 'funnel' => 'fa-filter', 'ageing' => 'fa-hourglass-half', 'topClients' => 'fa-trophy', 'stock' => 'fa-boxes-stacked'];
$subs = ['payments' => 'Tax invoices dated in the range', 'leadTemp' => 'Open leads now', 'projectStage' => 'Converted leads now', 'invoiceMonth' => 'Invoiced and received',
    'quoteMonth' => 'Won, open and lost', 'funnel' => ucfirst($when), 'ageing' => 'Still to collect, by invoice age',
    'topClients' => 'Billed, ' . $when, 'stock' => 'Active products'];
$presets = ['6' => 'Last 6 months', '12' => 'Last 12 months', 'fy' => 'This financial year', 'lfy' => 'Last financial year'];
?>
<div class="gd-charts-head">
    <span><i class="fas fa-chart-pie me-2"></i>Insights</span>
    <?php if (\common\components\UserAccess::checkAccess('settings/company')): ?>
        <?= Html::a('<i class="fas fa-sliders me-1"></i>Choose charts', ['/settings/company', 'tab' => 'dashboard'], ['class' => 'small', 'encode' => false]) ?>
    <?php endif; ?>
</div>
<div class="row g-3 mb-3 gd-charts">
    <?php foreach ($charts as $key => $data): [$title] = GdCharts::CHARTS[$key]; $monthly = in_array($key, ['invoiceMonth', 'quoteMonth', 'payments'], true);
        // Payments: short ranges too, as "how much of this month's billing is in" is the usual question.
        $opts = $key === 'payments' ? ['1' => 'This month', '3' => 'Last 3 months'] + $presets : $presets; ?>
    <div class="col-lg-6">
        <div class="card h-100 gd-chart" data-chart="<?= $key ?>">
            <div class="card-header gd-chart-head">
                <div class="gd-chart-title">
                    <span><i class="fas <?= $icons[$key] ?> text-primary me-2"></i><?= Html::encode($title) ?></span>
                    <span class="gd-chart-sub"><?= Html::encode($subs[$key]) ?></span>
                </div>
                <div class="gd-chart-tools">
                    <?php if ($key === 'quoteMonth'): ?>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Show value or count">
                        <button type="button" class="btn btn-outline-secondary active" data-measure="value">Value</button>
                        <button type="button" class="btn btn-outline-secondary" data-measure="count">Count</button>
                    </div>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-table-toggle title="Show the numbers as a table" aria-pressed="false"><i class="fas fa-table"></i></button>
                </div>
            </div>
            <?php if ($monthly): ?>
            <div class="gd-chart-filter">
                <label class="visually-hidden" for="<?= $key ?>-preset">Range</label>
                <select class="form-select form-select-sm" id="<?= $key ?>-preset" data-preset>
                    <?php foreach ($opts as $v => $l): ?><option value="<?= $v ?>" <?= (string)$v === '12' ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                    <option value="custom">Custom</option>
                </select>
                <label class="visually-hidden" for="<?= $key ?>-from">From month</label>
                <input type="month" class="form-control form-control-sm" id="<?= $key ?>-from" data-from value="<?= Html::encode($data['from']) ?>" max="<?= date('Y-m') ?>">
                <span class="gd-chart-lbl" aria-hidden="true">to</span>
                <label class="visually-hidden" for="<?= $key ?>-to">To month</label>
                <input type="month" class="form-control form-control-sm" id="<?= $key ?>-to" data-to value="<?= Html::encode($data['to']) ?>" max="<?= date('Y-m') ?>">
            </div>
            <?php endif; ?>
            <div class="card-body">
                <div class="gd-chart-summary" data-summary></div>
                <div class="gd-chart-body" data-body>
                    <div class="gd-chart-canvas"><canvas aria-label="<?= Html::encode($title) ?> chart" role="img"></canvas></div>
                    <div class="gd-chart-legend" data-legend></div>
                </div>
                <div class="gd-empty d-none" data-empty><i class="fas fa-chart-simple"></i>No data to show yet.</div>
                <div class="gd-chart-table d-none" data-table></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
