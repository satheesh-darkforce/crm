<?php
/**
 * "Update stock" dialog: add stock, remove stock or set the counted quantity.
 * One modal per page; buttons open it with data-stock-product="id" and
 * data-stock-name / data-stock-unit / data-stock-qty / data-stock-decimals.
 * The quantity may be entered in any unit of the same kind (Gram for a Kg
 * product); the server converts it (Product::convertQty()).
 *
 * @var yii\web\View $this
 * @var string $back  'stock' | 'view' — where to return after saving
 */

use backend\models\Product;
use yii\bootstrap5\Html;
use yii\helpers\Json;
use yii\helpers\Url;
?>
<div class="modal fade" id="stockModal" data-unit-factors="<?= Html::encode(Json::encode(Product::UNIT_FACTORS)) ?>" data-count-units="<?= Html::encode(Json::encode(array_values(array_filter(array_keys(Product::unitOptions()), fn($u) => !Product::unitAllowsDecimals($u))))) ?>" tabindex="-1" aria-labelledby="stockModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" id="stock-form" data-action="<?= Html::encode(Url::to(['/product/stock-adjust', 'id' => '__ID__'])) ?>">
            <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
            <?= Html::hiddenInput('back', $back) ?>
            <div class="modal-header">
                <h5 class="modal-title" id="stockModalTitle">Update stock</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="fw-semibold" data-stock-title></div>
                <div class="small text-muted mb-3">Now in stock: <b data-stock-now></b></div>

                <div class="btn-group w-100 mb-3" role="group" aria-label="What happened">
                    <input type="radio" class="btn-check" name="mode" id="sm-in" value="in" checked>
                    <label class="btn btn-outline-success btn-sm" for="sm-in"><i class="fas fa-plus me-1"></i>Stock in</label>
                    <input type="radio" class="btn-check" name="mode" id="sm-out" value="out">
                    <label class="btn btn-outline-danger btn-sm" for="sm-out"><i class="fas fa-minus me-1"></i>Remove</label>
                    <input type="radio" class="btn-check" name="mode" id="sm-set" value="set">
                    <label class="btn btn-outline-secondary btn-sm" for="sm-set"><i class="fas fa-clipboard-check me-1"></i>Set count</label>
                </div>

                <label class="form-label small fw-semibold" for="sm-qty" data-stock-qty-label>Quantity received</label>
                <div class="input-group input-group-sm mb-1">
                    <input type="number" class="form-control num" name="qty" id="sm-qty" min="0" step="any" required>
                    <select class="form-select" name="unit" id="sm-unit" style="max-width:110px" aria-label="Unit"></select>
                </div>
                <div class="form-text mb-3" data-stock-preview></div>

                <label class="form-label small fw-semibold" for="sm-note">Note <span class="text-muted fw-normal" data-stock-note-hint>(optional — supplier, bill no.)</span></label>
                <input type="text" class="form-control form-control-sm" name="note" id="sm-note" maxlength="500" placeholder="e.g. Purchase bill 1452 from GreenTech">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-check me-1"></i>Save</button>
            </div>
        </form>
    </div>
</div>
<?php $this->registerJs(<<<'JS'
(function () {
    var $m = $('#stockModal'), $f = $('#stock-form'), now = 0, unit = '';
    var factors = $m.data('unit-factors') || {}, counts = $m.data('count-units') || [];
    // qty in unit a expressed in unit b (null = cannot convert)
    function conv(q, a, b) {
        if (a === b) { return q; }
        var fa = factors[a], fb = factors[b];
        return fa && fb && fa[0] === fb[0] ? Math.round(q * fa[1] / fb[1] * 1000) / 1000 : null;
    }
    function fmt(v) { return (Math.round(v * 1000) / 1000).toLocaleString('en-IN', {maximumFractionDigits: 3}); }
    function mode() { return $f.find('[name=mode]:checked').val(); }
    function refresh() {
        var m = mode(), entered = $('#sm-unit').val() || unit, raw = parseFloat($('#sm-qty').val());
        var q = isNaN(raw) ? NaN : conv(raw, entered, unit), after = null;
        $('#sm-qty').attr('step', counts.indexOf(entered) !== -1 ? '1' : 'any');
        $f.find('[data-stock-qty-label]').text(m === 'in' ? 'Quantity received' : (m === 'out' ? 'Quantity to remove' : 'Counted quantity in stock'));
        $f.find('[data-stock-note-hint]').text(m === 'in' ? '(optional — supplier, bill no.)' : '(required — e.g. damaged, recount)');
        $('#sm-note').prop('required', m !== 'in');
        if (q !== null && !isNaN(q)) { after = m === 'in' ? now + q : (m === 'out' ? now - q : q); }
        var $p = $f.find('[data-stock-preview]'), u = $('<i>').text(unit).html();
        if (after === null) { $p.text(''); $f.find('[type=submit]').prop('disabled', false); return; }
        var whole = counts.indexOf(unit) !== -1 && Math.abs(q - Math.round(q)) > 0.0005;
        $p.html((entered !== unit ? '= <b>' + fmt(q) + ' ' + u + '</b> · ' : '') + 'Stock after saving: <b>' + fmt(after) + ' ' + u + '</b>' +
            (whole ? '<br>' + u + ' is counted in whole numbers.' : (after < 0 ? '<br>Not enough stock to remove that much.' : '')))
          .toggleClass('text-danger', after < 0 || whole);
        $f.find('[type=submit]').prop('disabled', after < 0 || whole);
    }
    $(document).on('click', '[data-stock-product]', function (e) {
        e.preventDefault();
        var $b = $(this);
        now = parseFloat($b.data('stock-qty')) || 0;
        unit = String($b.data('stock-unit') || '');
        $f.attr('action', $f.data('action').replace('__ID__', $b.data('stock-product')));
        $f.find('[data-stock-title]').text($b.data('stock-name'));
        $f.find('[data-stock-now]').text(fmt(now) + ' ' + unit);
        var $u = $('#sm-unit').empty(), grp = factors[unit] ? factors[unit][0] : null;
        $u.append($('<option>').val(unit).text(unit));
        Object.keys(factors).forEach(function (k) { if (k !== unit && grp && factors[k][0] === grp) { $u.append($('<option>').val(k).text(k)); } });
        $u.prop('disabled', false).toggleClass('pe-none', $u.children().length < 2);
        $('#sm-qty').val('').attr('step', String($b.data('stock-decimals')) === '1' ? 'any' : '1');
        $('#sm-note').val('');
        $('#sm-in').prop('checked', true);
        refresh();
        bootstrap.Modal.getOrCreateInstance($m[0]).show();
        setTimeout(function () { $('#sm-qty').trigger('focus'); }, 300);
    });
    $f.on('change input', '[name=mode], #sm-qty, #sm-unit', refresh);
})();
JS); ?>
