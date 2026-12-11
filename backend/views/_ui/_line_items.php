<?php
/**
 * Line-item editor for quotations and invoices.
 *
 * Pick a product (search by name or code) and its description, HSN/SAC, unit,
 * unit price and GST fill in; quantity is entered in the product's unit. Every
 * field stays editable. Totals update live; the server recalculates on save
 * (LineItems::read()).
 *
 * Each catalogue product shows its stock under the picker (out of stock, only
 * N in stock, low stock); quotations and invoices can still be saved — stock
 * only goes down when an invoice is dispatched.
 *
 * @var yii\web\View $this
 * @var string $name      field prefix, e.g. 'QuoteItems' → QuoteItems[0][quantity]
 * @var array  $lines     rows as LineItems / ClientQuotationItem::toLine() return them
 * @var int    $taxMode   LineItems::TAX_* (initial)
 * @var string|null $taxModeInput  CSS selector of a select that changes the tax mode live
 * @var string|null $totalTarget   CSS selector of an input to fill with the rounded total
 * @var string[] $errors
 */

use backend\assets\LineItemsAsset;
use backend\components\LineItems;
use backend\models\Product;
use yii\bootstrap5\Html;
use yii\helpers\Json;
use yii\helpers\Url;

LineItemsAsset::register($this);
$lines   = $lines ?: [[]];
$errors  = $errors ?? [];
$units   = Product::unitOptions();
$gst     = Product::gstOptions();
$countUnits = [];
foreach (Product::UNIT_GROUPS as $g) {
    if (!$g['decimals']) {
        $countUnits = array_merge($countUnits, array_keys($g['units']));
    }
}
// Stock of the products already on the lines (edit / re-shown form).
$lineIds  = array_values(array_filter(array_map(fn($l) => (int)($l['product_id'] ?? 0), $lines)));
$products = $lineIds ? Product::find()->where(['id' => $lineIds])->indexBy('id')->all() : [];
$reserved = $lineIds ? \backend\components\Stock::reserved($lineIds) : [];
$fmt = fn($v, int $d = 2) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float)$v, $d, '.', ''), '0'), '.');

$row = function (int $i, array $l) use ($name, $units, $gst, $fmt, $products, $reserved) {
    $f = fn(string $k) => $name . "[$i][$k]";
    $productLabel = '';
    $stockAttr    = '';
    if (!empty($l['product_id'])) {
        $p = $products[(int)$l['product_id']] ?? null;
        if ($p) {
            $stockAttr = ' data-stock="' . Html::encode(Json::encode($p->toPickerArray($reserved[(int)$p->id] ?? 0.0))) . '"';
        }
        $productLabel = $p ? trim(($p->product_code ? $p->product_code . ' · ' : '') . $p->item_name) : 'Product #' . (int)$l['product_id'];
    }
    ob_start(); ?>
    <div class="li-row" data-line<?= $stockAttr ?>>
        <div class="li-cell li-num" aria-hidden="true"><span class="li-index"><?= $i + 1 ?></span></div>
        <div class="li-cell li-item">
            <label class="li-label">Product</label>
            <select class="form-select form-select-sm js-li-product" name="<?= $f('product_id') ?>" aria-label="Product">
                <?php if (!empty($l['product_id'])): ?><option value="<?= (int)$l['product_id'] ?>" selected><?= Html::encode($productLabel) ?></option><?php endif; ?>
            </select>
            <div class="li-stock js-li-stock" aria-live="polite"></div>
        </div>
        <div class="li-cell li-qty">
            <label class="li-label">Qty</label>
            <input type="number" class="form-control form-control-sm num js-li-qty" name="<?= $f('quantity') ?>" value="<?= $fmt($l['quantity'] ?? '', 3) ?>" min="0" step="any" placeholder="0" aria-label="Quantity">
        </div>
        <div class="li-cell li-unit">
            <label class="li-label">Unit</label>
            <?= Html::dropDownList($f('unit'), $l['unit'] ?? '', $units, ['class' => 'form-select form-select-sm js-li-unit', 'prompt' => 'Unit', 'aria-label' => 'Unit']) ?>
        </div>
        <div class="li-cell li-price">
            <label class="li-label">Unit price</label>
            <div class="li-money">
                <span aria-hidden="true">₹</span>
                <input type="number" class="form-control form-control-sm num js-li-price" name="<?= $f('unit_price') ?>" value="<?= $fmt($l['unit_price'] ?? '') ?>" min="0" step="0.01" placeholder="0.00" aria-label="Unit price">
            </div>
        </div>
        <div class="li-cell li-disc">
            <label class="li-label">Disc %</label>
            <input type="number" class="form-control form-control-sm num js-li-disc" name="<?= $f('discount_percent') ?>" value="<?= $fmt($l['discount_percent'] ?? '') ?>" min="0" max="100" step="0.01" placeholder="0" aria-label="Discount percent">
        </div>
        <div class="li-cell li-gst">
            <label class="li-label">GST</label>
            <?= Html::dropDownList($f('gst_rate'), isset($l['gst_rate']) && $l['gst_rate'] !== '' ? (string)(float)$l['gst_rate'] : '18', $gst, ['class' => 'form-select form-select-sm js-li-gst', 'aria-label' => 'GST rate']) ?>
        </div>
        <div class="li-cell li-amount">
            <label class="li-label">Amount</label>
            <div class="num li-amount-v js-li-amount">—</div>
            <div class="li-amount-sub js-li-amount-sub"></div>
        </div>
        <div class="li-cell li-remove">
            <button type="button" class="li-x js-li-remove" title="Remove item" aria-label="Remove item"><i class="fas fa-trash-can"></i></button>
        </div>
        <div class="li-cell li-desc">
            <label class="li-label">Description</label>
            <input type="text" class="form-control form-control-sm js-li-desc" name="<?= $f('description') ?>" value="<?= Html::encode($l['description'] ?? '') ?>" maxlength="500" placeholder="Description shown on the document (filled from the product)" aria-label="Description">
        </div>
        <div class="li-cell li-hsn">
            <label class="li-label">HSN / SAC</label>
            <input type="text" class="form-control form-control-sm mono js-li-hsn" name="<?= $f('hsn_sac') ?>" value="<?= Html::encode($l['hsn_sac'] ?? '') ?>" maxlength="8" inputmode="numeric" placeholder="HSN / SAC" aria-label="HSN / SAC">
        </div>
    </div>
    <?php return ob_get_clean();
};
?>
<div class="li-editor" data-line-items
     data-name="<?= Html::encode($name) ?>"
     data-search-url="<?= Html::encode(Url::to(['/product/search'])) ?>"
     data-tax-mode="<?= (int)$taxMode ?>"
     data-tax-mode-input="<?= Html::encode($taxModeInput ?? '') ?>"
     data-total-target="<?= Html::encode($totalTarget ?? '') ?>"
     data-count-units="<?= Html::encode(Json::encode($countUnits)) ?>"
     data-unit-factors="<?= Html::encode(Json::encode(Product::UNIT_FACTORS)) ?>">

    <?php if ($errors): ?>
        <div class="alert alert-danger py-2 small mb-2"><ul class="mb-0 ps-3"><?php foreach ($errors as $e): ?><li><?= Html::encode($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="li-head" aria-hidden="true">
        <div>#</div><div>Product &amp; description</div><div>Qty</div><div>Unit</div><div>Unit price</div><div>Disc %</div><div>GST</div><div class="text-end">Amount</div><div></div>
    </div>
    <div class="li-body" data-lines>
        <?php foreach (array_values($lines) as $i => $l): ?>
            <?= $row($i, $l) ?>
        <?php endforeach; ?>
    </div>
    <template data-line-template><?= $row(999999, []) ?></template>

    <div class="li-footer">
        <div class="li-add-wrap">
            <button type="button" class="li-add js-li-add"><i class="fas fa-plus"></i>Add item</button>
            <div class="small text-muted mt-2">Pick a product and its price, unit and GST fill in — you can still change them. Press <kbd>Enter</kbd> in the last row to add another.</div>
        </div>
        <table class="li-totals" aria-live="polite">
            <tr><th>Sub-total</th><td class="num js-li-t-sub">₹0.00</td></tr>
            <tr class="js-li-t-disc-row d-none"><th>Discount</th><td class="num js-li-t-disc">−₹0.00</td></tr>
            <tr><th>Taxable amount</th><td class="num js-li-t-taxable">₹0.00</td></tr>
            <tbody class="js-li-t-gst"></tbody>
            <tr class="li-grand"><th>Total</th><td class="num js-li-t-grand">₹0</td></tr>
        </table>
    </div>
</div>
