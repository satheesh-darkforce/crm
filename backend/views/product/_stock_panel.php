<?php
/**
 * Stock block on the product page: alert, on hand / reserved / available /
 * minimum, "Update stock" and the latest history rows.
 *
 * @var yii\web\View $this
 * @var backend\models\Product $model
 * @var float $reserved
 * @var backend\models\StockMovement[] $movements
 */

use backend\components\Stock;
use backend\models\Product;
use common\components\UserAccess;
use yii\bootstrap5\Html;

[$state, $stateLabel, $tone] = Stock::state($model);
$unit      = Html::encode($model->units ?: '');
$onHand    = (float)$model->stock_qty;
$available = round($onHand - $reserved, 3);
$canAdjust = UserAccess::checkAccess('product/stock-adjust');
$users     = \backend\models\User::displayNames(array_map(fn($m) => (int)$m->created_by, $movements));
$btnData   = ['stock-product' => $model->id, 'stock-name' => $model->item_name, 'stock-unit' => $model->units,
              'stock-qty' => Stock::fmt($onHand), 'stock-decimals' => Product::unitAllowsDecimals($model->units) ? '1' : '0'];
?>
<?php if ($state === 'out' || $state === 'low'): ?>
    <div class="alert alert-<?= $state === 'out' ? 'danger' : 'warning' ?> d-flex flex-wrap align-items-center gap-2 py-2">
        <div class="flex-grow-1" style="min-width:12rem"><i class="fas fa-triangle-exclamation me-1"></i>
            <b><?= $state === 'out' ? 'Out of stock.' : 'Low stock.' ?></b>
            <?= $state === 'out' ? 'This product cannot be dispatched until stock is added.'
                : 'Only ' . Stock::fmt($onHand) . ' ' . $unit . ' left (minimum ' . Stock::fmt($model->min_stock) . ' ' . $unit . '). Please update stock.' ?>
        </div>
        <?php if ($canAdjust): ?><?= Html::a('Update stock', '#', ['class' => 'btn btn-sm text-nowrap btn-' . ($state === 'out' ? 'danger' : 'warning'), 'data' => $btnData]) ?><?php endif; ?>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-header ui-section stock-card-head">
        <span>Stock <span class="ui-pill tone-<?= $tone ?> ms-1"><?= $stateLabel ?></span></span>
        <span class="acts">
        <?php if (UserAccess::checkAccess('product/stock')): ?>
            <?= Html::a('<i class="fas fa-clock-rotate-left me-1"></i>Full history', ['stock-history', 'product_id' => $model->id], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
        <?php endif; ?>
        <?php if ($canAdjust): ?>
            <?= Html::a('<i class="fas fa-boxes-stacked me-1"></i>Update stock', '#', ['class' => 'btn btn-primary btn-sm', 'encode' => false, 'data' => $btnData]) ?>
        <?php endif; ?>
        </span>
    </div>
    <div class="card-body pb-2">
        <div class="row g-2 text-center mb-2">
            <div class="col-6 col-md-3"><div class="small text-muted">On hand</div><div class="fs-5 fw-bold num"><?= Stock::fmt($onHand) ?> <small class="text-muted fw-normal"><?= $unit ?></small></div></div>
            <div class="col-6 col-md-3"><div class="small text-muted" title="On confirmed invoices that are not dispatched yet">Awaiting dispatch</div><div class="fs-5 fw-bold num"><?= Stock::fmt($reserved) ?> <small class="text-muted fw-normal"><?= $unit ?></small></div></div>
            <div class="col-6 col-md-3"><div class="small text-muted" title="On hand minus awaiting dispatch">Available to sell</div><div class="fs-5 fw-bold num <?= $available <= 0 ? 'text-danger' : '' ?>"><?= Stock::fmt($available) ?> <small class="text-muted fw-normal"><?= $unit ?></small></div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">Minimum (alert)</div><div class="fs-5 fw-bold num"><?= $model->min_stock !== null ? Stock::fmt($model->min_stock) . ' <small class="text-muted fw-normal">' . $unit . '</small>' : '<span class="text-muted fw-normal fs-6">Not set</span>' ?></div></div>
        </div>
    </div>
    <?php if (!$movements): ?>
        <div class="card-body pt-0"><p class="text-muted small mb-0">No stock changes yet. Use <b>Update stock</b> to enter what you have.</p></div>
    <?php endif; ?>
</div>

<?php if ($movements): ?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header ui-section">Recent stock changes</div>
        <div class="table-responsive">
            <table class="table list-table ui-table stack mb-0">
                <thead class="table-light"><tr><th>Date</th><th>Type</th><th class="text-end">Change</th><th class="text-end">Balance</th><th>Reference / note</th><th>By</th></tr></thead>
                <tbody>
                <?php foreach ($movements as $m): $chg = (float)$m->qty_change; ?>
                    <tr>
                        <td class="text-nowrap" data-label="Date"><span class="stock-qty"><?= date('d M Y', strtotime($m->created_at)) ?> <span class="p-sub"><?= date('h:i A', strtotime($m->created_at)) ?></span></span></td>
                        <td data-label="Type"><span class="ui-pill tone-<?= $m->getTypeTone() ?>"><?= Html::encode($m->getTypeLabel()) ?></span></td>
                        <td class="text-end num fw-semibold <?= $chg < 0 ? 'text-danger' : ($chg > 0 ? 'text-success' : 'text-muted') ?>" data-label="Change"><span class="stock-qty"><?= $chg ? ($chg > 0 ? '+' : '') . Stock::fmt($chg) : '—' ?><?php if ($chg): ?><span class="u"><?= $unit ?></span><?php endif; ?></span></td>
                        <td class="text-end num" data-label="Balance"><span class="stock-qty"><?= Stock::fmt($m->balance_after) ?><span class="u"><?= $unit ?></span></span></td>
                        <td data-label="Reference"><div class="stock-ref">
                            <?php if ($m->ref_type === 'invoice' && $m->ref_id): ?>
                                <?= Html::a(Html::encode($m->ref_no ?: 'Invoice'), ['/invoice/view', 'id' => $m->ref_id], ['target' => '_blank', 'class' => 'ref-no']) ?>
                            <?php endif; ?>
                            <?php if ($m->note): ?><span class="ref-note"><?= Html::encode($m->note) ?></span><?php endif; ?>
                        </div></td>
                        <td class="text-nowrap" data-label="By"><?= Html::encode($users[(int)$m->created_by] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
</div>
<?php endif; ?>
<?php if ($canAdjust) { echo $this->render('_stock_modal', ['back' => 'view']); } ?>
