<?php
/** @var yii\web\View $this */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var array<int,float> $reserved  product_id => qty awaiting dispatch */
/** @var array $counts  total, low, out */
/** @var array $filters  q, show */
/** @var bool $canAdjust */

use backend\components\Stock;
use backend\models\Product;
use yii\bootstrap5\Html;

$this->title = 'Stock';

$rows       = $dataProvider->getModels();
$pagination = $dataProvider->getPagination();
$sort       = $dataProvider->getSort();
$total      = $dataProvider->getTotalCount();
$offset     = $pagination ? $pagination->getOffset() : 0;
$show       = $filters['show'];
$tab = fn(string $key, string $label, int $n, string $tone = '') => Html::a(
    $label . ' <span class="badge ' . ($tone ?: 'text-bg-light') . ' ms-1">' . number_format($n) . '</span>',
    ['stock', 'show' => $key === 'all' ? null : $key, 'q' => $filters['q'] ?: null],
    ['class' => 'btn btn-sm ' . ($show === $key ? 'btn-primary' : 'btn-outline-secondary'), 'encode' => false]);
?>
<div class="ui-page product-index">
    <?= $this->render('@backend/views/_ui/_head', [
        'title'   => 'Stock',
        'sub'     => 'On hand, awaiting dispatch and available for every product. Stock goes down only when an invoice is dispatched.',
        'actions' => Html::a('<i class="fas fa-clock-rotate-left me-1"></i>Stock history', ['stock-history'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]),
        'route'   => 'stock',
        'filters' => [
            ['type' => 'text', 'name' => 'q', 'label' => 'Product', 'placeholder' => 'Name or code', 'col' => 'col-lg-4 col-md-6'],
        ],
    ]) ?>

    <?php if (($counts['low'] ?? 0) > 0): ?>
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 py-2">
            <div class="flex-grow-1" style="min-width:12rem"><i class="fas fa-triangle-exclamation me-1"></i><b><?= number_format($counts['low']) ?> product<?= $counts['low'] == 1 ? ' is' : 's are' ?> at or below minimum stock.</b> Please update stock.</div>
            <?php if ($show !== 'low'): ?><?= Html::a('Show them', ['stock', 'show' => 'low'], ['class' => 'btn btn-sm btn-warning text-nowrap']) ?><?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <?= $tab('all', 'All products', $counts['total'] ?? 0) ?>
        <?= $tab('low', 'Low stock', $counts['low'] ?? 0, ($counts['low'] ?? 0) ? 'text-bg-warning' : '') ?>
        <?= $tab('out', 'Out of stock', $counts['out'] ?? 0, ($counts['out'] ?? 0) ? 'text-bg-danger' : '') ?>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table list-table ui-table stack acts-bottom mb-0">
                <thead class="table-light">
                <tr>
                    <th style="width:40px">#</th>
                    <th><?= $sort->link('item_name') ?></th>
                    <th class="text-end"><?= $sort->link('stock_qty') ?></th>
                    <th class="text-end" title="On confirmed invoices not yet dispatched">Awaiting dispatch</th>
                    <th class="text-end" title="On hand minus awaiting dispatch">Available</th>
                    <th class="text-end">Minimum</th>
                    <th>Status</th>
                    <th class="text-end" style="width:150px"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr class="ui-empty-row"><td colspan="8" class="ui-empty-cell">
                        <?= $this->render('@backend/views/_ui/_empty', ['icon' => 'boxes-stacked', 'title' => $show === 'all' && $filters['q'] === '' ? 'No products yet' : 'Nothing here',
                            'text' => $show === 'low' ? 'No product is at or below its minimum stock.' : ($show === 'out' ? 'Every product has stock.' : null)]) ?>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $i => $p): /** @var Product $p */
                    [$state, $label, $tone] = Stock::state($p);
                    $res   = $reserved[(int)$p->id] ?? 0.0;
                    $avail = round((float)$p->stock_qty - $res, 3);
                    $unit  = Html::encode($p->units ?: ''); ?>
                    <tr class="<?= (int)$p->is_active ? '' : 'is-inactive' ?>">
                        <td class="cell-num muted"><?= $offset + $i + 1 ?></td>
                        <td class="cell-title">
                            <?= Html::a(Html::encode($p->item_name), ['view', 'id' => $p->id], ['class' => 'p-title text-decoration-none']) ?>
                            <div class="p-sub"><?= Html::encode(implode(' · ', array_filter([$p->product_code, $p->category->name ?? null]))) ?></div>
                        </td>
                        <td class="text-end num fw-semibold" data-label="On hand"><span class="stock-qty"><?= Stock::fmt($p->stock_qty) ?><span class="u"><?= $unit ?></span></span></td>
                        <td class="text-end num" data-label="Awaiting dispatch"><?php if ($res): ?><span class="stock-qty"><?= Stock::fmt($res) ?><span class="u"><?= $unit ?></span></span><?php else: ?>—<?php endif; ?></td>
                        <td class="text-end num <?= $avail <= 0 ? 'text-danger fw-semibold' : '' ?>" data-label="Available"><span class="stock-qty"><?= Stock::fmt($avail) ?><span class="u"><?= $unit ?></span></span></td>
                        <td class="text-end num" data-label="Minimum"><?php if ($p->min_stock !== null): ?><span class="stock-qty"><?= Stock::fmt($p->min_stock) ?><span class="u"><?= $unit ?></span></span><?php else: ?><span class="text-muted">—</span><?php endif; ?></td>
                        <td data-label="Status"><span class="ui-pill tone-<?= $tone ?>"><?= $label ?></span></td>
                        <td class="cell-actions text-end text-nowrap">
                            <?php if ($canAdjust): ?>
                                <?= Html::a('<i class="fas fa-boxes-stacked me-1"></i>Update', '#', ['class' => 'btn btn-sm btn-outline-primary', 'encode' => false, 'data' => [
                                    'stock-product' => $p->id, 'stock-name' => $p->item_name, 'stock-unit' => $p->units,
                                    'stock-qty' => Stock::fmt($p->stock_qty), 'stock-decimals' => Product::unitAllowsDecimals($p->units) ? '1' : '0']]) ?>
                            <?php endif; ?>
                            <?= Html::a('<i class="fas fa-clock-rotate-left"></i>', ['stock-history', 'product_id' => $p->id], ['class' => 'btn btn-sm btn-outline-secondary', 'encode' => false, 'title' => 'History', 'aria-label' => 'Stock history of ' . $p->item_name]) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->render('@backend/views/_ui/_pager', ['pagination' => $pagination, 'total' => $total, 'count' => count($rows), 'noun' => 'products']) ?>
    </div>
</div>
<?php if ($canAdjust) { echo $this->render('_stock_modal', ['back' => 'stock']); } ?>
