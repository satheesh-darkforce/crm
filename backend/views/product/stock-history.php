<?php
/** @var yii\web\View $this */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var array<int,string> $users     user_id => name */
/** @var array<int,string> $products  id => name (filter) */
/** @var array $filters  product_id, type, from, to */

use backend\components\Stock;
use backend\models\StockMovement;
use yii\bootstrap5\Html;

$this->title = 'Stock history';

$rows       = $dataProvider->getModels();
$pagination = $dataProvider->getPagination();
$total      = $dataProvider->getTotalCount();
$product    = $filters['product_id'] ? ($products[$filters['product_id']] ?? null) : null;
?>
<div class="ui-page product-index">
    <?= $this->render('@backend/views/_ui/_head', [
        'title'   => 'Stock history' . ($product ? ' — ' . $product : ''),
        'sub'     => number_format($total) . ' stock change' . ($total == 1 ? '' : 's') . ' · every stock in, dispatch and correction, newest first',
        'actions' => Html::a('<i class="fas fa-boxes-stacked me-1"></i>Stock', ['stock'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]),
        'route'   => 'stock-history',
        'filters' => [
            ['type' => 'select', 'name' => 'product_id', 'label' => 'Product', 'data' => $products, 'placeholder' => 'All products', 'col' => 'col-lg-3 col-md-6'],
            ['type' => 'dropdown', 'name' => 'type', 'label' => 'Type', 'data' => StockMovement::typeOptions(), 'placeholder' => 'All types', 'col' => 'col-lg-2 col-md-6'],
            ['type' => 'date', 'name' => 'from', 'label' => 'From', 'col' => 'col-lg-2 col-md-6'],
            ['type' => 'date', 'name' => 'to', 'label' => 'To', 'col' => 'col-lg-2 col-md-6'],
        ],
    ]) ?>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table list-table ui-table stack mb-0">
                <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Product</th>
                    <th>Type</th>
                    <th class="text-end">Change</th>
                    <th class="text-end">Balance</th>
                    <th>Reference / note</th>
                    <th>By</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr class="ui-empty-row"><td colspan="7" class="ui-empty-cell">
                        <?= $this->render('@backend/views/_ui/_empty', ['icon' => 'clock-rotate-left', 'title' => 'No stock changes found',
                            'text' => 'Stock in, dispatches and corrections appear here.']) ?>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $m): /** @var StockMovement $m */
                    $chg  = (float)$m->qty_change;
                    $unit = Html::encode($m->product->units ?? ''); ?>
                    <tr>
                        <td class="text-nowrap" data-label="Date"><span class="stock-qty"><?= date('d M Y', strtotime($m->created_at)) ?> <span class="p-sub"><?= date('h:i A', strtotime($m->created_at)) ?></span></span></td>
                        <td class="cell-title" data-label="Product">
                            <?= $m->product ? Html::a(Html::encode($m->product->item_name), ['view', 'id' => $m->product_id], ['class' => 'p-title text-decoration-none']) : 'Product #' . (int)$m->product_id ?>
                        </td>
                        <td data-label="Type"><span class="ui-pill tone-<?= $m->getTypeTone() ?>"><?= Html::encode($m->getTypeLabel()) ?></span></td>
                        <td class="text-end num fw-semibold <?= $chg < 0 ? 'text-danger' : ($chg > 0 ? 'text-success' : 'text-muted') ?>" data-label="Change"><span class="stock-qty"><?= $chg ? ($chg > 0 ? '+' : '') . Stock::fmt($chg) : '—' ?><?php if ($chg): ?><span class="u"><?= $unit ?></span><?php endif; ?></span></td>
                        <td class="text-end num" data-label="Balance"><span class="stock-qty"><?= Stock::fmt($m->balance_after) ?><span class="u"><?= $unit ?></span></span></td>
                        <td data-label="Reference"><div class="stock-ref">
                            <?php if ($m->ref_type === 'invoice' && $m->ref_id): ?>
                                <?= Html::a('<i class="fas fa-file-invoice me-1"></i>' . Html::encode($m->ref_no ?: 'Invoice'), ['/invoice/view', 'id' => $m->ref_id], ['encode' => false, 'target' => '_blank', 'class' => 'ref-no']) ?>
                            <?php endif; ?>
                            <?php if ($m->note): ?><span class="ref-note"><?= Html::encode($m->note) ?></span><?php endif; ?>
                        </div></td>
                        <td class="text-nowrap" data-label="By"><?= Html::encode($users[(int)$m->created_by] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->render('@backend/views/_ui/_pager', ['pagination' => $pagination, 'total' => $total, 'count' => count($rows), 'noun' => 'changes']) ?>
    </div>
</div>
