/**
 * Line-item editor (views/_ui/_line_items.php) — quotations and invoices.
 *
 * Product search (Select2 + product/search), fills description / HSN / unit /
 * price / GST from the product, live line amounts and totals (same maths as
 * LineItems::read() on the server, which recalculates on save).
 * Stock: under each product, "Out of stock" / "Only N in stock" / "Low stock"
 * warnings against the quantity entered (stock itself changes only on dispatch).
 * Loaded by LineItemsAsset.
 */
(function ($) {
    'use strict';

    var TAX_INTRA = 1, TAX_INTER = 2, TAX_NONE = 3;

    function r2(v) { return Math.round((v + Number.EPSILON) * 100) / 100; }
    function money(v, dp) {
        dp = dp === undefined ? 2 : dp;
        return '₹' + Number(v).toLocaleString('en-IN', {minimumFractionDigits: dp, maximumFractionDigits: dp});
    }
    function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }

    function qtyFmt(v) { return (Math.round(v * 1000) / 1000).toLocaleString('en-IN', {maximumFractionDigits: 3}); }

    // qty in unit a expressed in unit b, using the unit table from the server (null = cannot convert).
    function convQty($ed, q, a, b) {
        if (!a || a === b) { return q; }
        var f = $ed.data('unit-factors') || {}, fa = f[a], fb = f[b];
        return fa && fb && fa[0] === fb[0] ? Math.round(q * fa[1] / fb[1] * 1000) / 1000 : null;
    }

    // Stock line under the product picker. p = picker row (stock null for services).
    // Stock is kept in the product's unit; a line in another unit of the same kind
    // (Gram on a Kg product) is converted, one of another kind is flagged.
    function stockNote($row) {
        var p = $row.data('stockInfo'), $n = $row.find('.js-li-stock'), $ed = $row.closest('[data-line-items]');
        if (!p || p.stock === null || p.stock === undefined) { $n.removeAttr('class').addClass('li-stock js-li-stock').empty(); return; }
        var lineUnit = $row.find('.js-li-unit').val() || p.unit, unit = p.unit ? ' ' + p.unit : '';
        var entered = num($row.find('.js-li-qty').val()), qty = convQty($ed, entered, lineUnit, p.unit);
        var stock = p.stock, reserved = p.reserved || 0, free = stock - reserved, tone, text;
        var asked = lineUnit !== p.unit && qty !== null && entered > 0 ? ' (' + qtyFmt(entered) + ' ' + lineUnit + ' = ' + qtyFmt(qty) + unit + ')' : '';
        var counts = $ed.data('count-units') || [];
        if (qty === null) {
            tone = 'out'; text = 'Stock is kept in ' + p.unit + ' — ' + lineUnit + ' cannot be converted, so this line cannot be dispatched. Use ' + p.unit + ' or a unit of the same kind.';
        } else if (counts.indexOf(p.unit) !== -1 && entered > 0 && Math.abs(qty - Math.round(qty)) > 0.0005) {
            tone = 'out'; text = p.unit + ' are counted whole — ' + qtyFmt(qty) + unit + ' cannot be dispatched.';
        } else if (stock <= 0) {
            tone = 'out'; text = 'Out of stock — product not available. Please update stock.';
        } else if (qty > stock + 0.0005) {
            tone = 'out'; text = 'Only ' + qtyFmt(stock) + unit + ' in stock — not enough for ' + qtyFmt(qty) + unit + asked + '.';
        } else if (reserved > 0 && qty > free + 0.0005) {
            tone = 'low'; text = qtyFmt(stock) + unit + ' in stock, but ' + qtyFmt(reserved) + unit + ' is waiting to be dispatched on other invoices.';
        } else if (p.min_stock !== null && stock <= p.min_stock) {
            tone = 'low'; text = 'Low stock: ' + qtyFmt(stock) + unit + ' left (minimum ' + qtyFmt(p.min_stock) + '). Please update stock.';
        } else {
            tone = 'ok'; text = qtyFmt(stock) + unit + ' in stock' + (reserved > 0 ? ' · ' + qtyFmt(free) + unit + ' available' : '') + asked;
        }
        $n.removeAttr('class').addClass('li-stock js-li-stock is-' + tone).text(text);
    }

    // Goods keep stock in their own unit: only units that convert to it can be picked
    // (Kg ⇄ Gram ⇄ Ton, Sq.ft ⇄ Sq.m …). Services and free-text lines take any unit.
    // The unit already on a saved line stays selectable even if it does not fit: a disabled
    // option is not posted, and the line must reach the server to be refused with a message.
    function limitUnits($row, $ed) {
        var p = $row.data('stockInfo'), tracked = p && p.stock !== null && p.stock !== undefined && p.unit;
        var $u = $row.find('.js-li-unit');
        $u.find('option').each(function () {
            if (this.value) { this.disabled = !!tracked && !this.selected && convQty($ed, 1, this.value, p.unit) === null; }
        });
        $u.attr('title', tracked ? 'Stocked in ' + p.unit + ' — only units that convert to ' + p.unit + ' can be used' : null);
    }

    // Unit changed on a line that has a price: the price was per the old unit, so convert it
    // (₹500 per Kg → ₹0.50 per Gram) and the amount stays the same for the same quantity.
    function convertPrice($row, $ed) {
        var $u = $row.find('.js-li-unit'), cur = $u.val() || '', prev = $row.data('unit') || '';
        var $p = $row.find('.js-li-price'), f = $ed.data('unit-factors') || {};
        if (prev && cur && prev !== cur && $p.val() !== '' && f[prev] && f[cur] && f[prev][0] === f[cur][0] && f[prev][1] !== f[cur][1]) {
            $p.val(r2(num($p.val()) * f[cur][1] / f[prev][1]));
        }
        $row.data('unit', cur);
    }

    function taxMode($ed) {
        var sel = $ed.data('tax-mode-input');
        var v = sel ? parseInt($(sel).val(), 10) : NaN;
        return isNaN(v) ? parseInt($ed.data('tax-mode'), 10) || TAX_INTRA : v;
    }

    function initProduct($row, $ed) {
        var $sel = $row.find('.js-li-product');
        if (!$.fn.select2 || $sel.data('select2')) { return; }
        $sel.select2({
            theme: 'krajee-bs5',
            width: '100%',
            allowClear: false,   // change by picking another product; the bin icon removes the row
            placeholder: 'Search products by name or code…',
            minimumInputLength: 0,
            ajax: {
                url: $ed.data('search-url'),
                dataType: 'json',
                delay: 250,
                data: function (p) { return {q: p.term || ''}; },
                processResults: function (r) {
                    return {results: ((r && r.results) || []).map(function (p) {
                        return {id: p.id, text: (p.code ? p.code + ' · ' : '') + p.name, product: p};
                    })};
                }
            },
            templateResult: function (item) {
                if (!item.product) { return item.text; }
                var p = item.product;
                var price = p.price === null ? 'No price set — enter the rate' : money(p.price) + (p.unit ? ' / ' + p.unit : '');
                var stock = '';
                if (p.stock !== null && p.stock !== undefined) {
                    stock = p.stock <= 0 ? '<span class="li-opt-stock is-out">Out of stock</span>'
                        : '<span class="li-opt-stock' + (p.min_stock !== null && p.stock <= p.min_stock ? ' is-low">Low stock: ' : '">In stock: ') + esc(qtyFmt(p.stock) + (p.unit ? ' ' + p.unit : '')) + '</span>';
                }
                return $('<div class="li-opt"><div class="li-opt-name">' + esc(item.text) + '</div>' +
                    '<div class="li-opt-meta">' + esc([p.category, price, p.gst_rate === null ? '' : 'GST ' + p.gst_rate + '%'].filter(Boolean).join(' · ')) + (stock ? ' · ' + stock : '') + '</div></div>');
            }
        }).on('select2:select', function (e) {
            var p = e.params.data.product;
            if (!p) { return; }
            $row.data('stockInfo', p);
            $row.find('.js-li-desc').val(p.name);
            $row.find('.js-li-hsn').val(p.hsn || '');
            if (p.unit) { $row.find('.js-li-unit').val(p.unit).trigger('change.select2'); }
            limitUnits($row, $ed);
            $row.data('unit', $row.find('.js-li-unit').val() || '');
            $row.find('.js-li-price').val(p.price === null ? '' : p.price);
            if (p.gst_rate !== null) { $row.find('.js-li-gst').val(String(p.gst_rate)).trigger('change.select2'); }
            var $qty = $row.find('.js-li-qty');
            if (!$qty.val()) { $qty.val(1); }
            stepFor($row, $ed);
            recalc($ed);
            stockNote($row);
            (p.price === null ? $row.find('.js-li-price') : $qty).trigger('focus').trigger('select');
        });
    }

    // Unit (searchable, 28 units) and GST rate as Select2, same look as every other dropdown.
    function initPickers($row) {
        if (!$.fn.select2) { return; }
        $row.find('.js-li-unit, .js-li-gst').each(function () {
            var $s = $(this);
            if ($s.data('select2')) { return; }
            var isUnit = $s.hasClass('js-li-unit');
            $s.select2({
                theme: 'krajee-bs5',
                width: '100%',
                dropdownAutoWidth: true,
                placeholder: isUnit ? 'Unit' : 'GST',
                minimumResultsForSearch: isUnit ? 6 : Infinity,
                // Units that do not convert to the product's stock unit are disabled (limitUnits) — leave them out of the list.
                templateResult: function (item) { return item.element && item.element.disabled ? null : item.text; }
            });
        });
    }

    // Count units take whole numbers; measured units allow decimals.
    function stepFor($row, $ed) {
        var counts = $ed.data('count-units') || [];
        var whole = counts.indexOf($row.find('.js-li-unit').val()) !== -1;
        $row.find('.js-li-qty').attr('step', whole ? '1' : 'any');
    }

    function recalc($ed) {
        var mode = taxMode($ed);
        var t = {sub: 0, disc: 0, taxable: 0, gst: 0, byRate: {}};
        $ed.find('[data-line]').each(function (i) {
            var $r = $(this);
            $r.find('.li-index').text(i + 1);
            // Same rounding as the server (LineItems::read): qty 3 decimals, price and discount 2.
            var qty = Math.round(num($r.find('.js-li-qty').val()) * 1000) / 1000, price = r2(num($r.find('.js-li-price').val()));
            var disc = r2(Math.min(100, Math.max(0, num($r.find('.js-li-disc').val()))));
            var rate = mode === TAX_NONE ? 0 : num($r.find('.js-li-gst').val());
            var gross = r2(qty * price), dAmt = r2(gross * disc / 100), taxable = r2(gross - dAmt), gst = r2(taxable * rate / 100);
            var filled = qty > 0 || price > 0;
            $r.find('.js-li-amount').text(filled ? money(r2(taxable + gst)) : '—');
            $r.find('.js-li-amount-sub').text(filled ? (money(taxable) + ' + ' + (mode === TAX_NONE ? 'no GST' : rate + '% GST')) : '');
            t.sub += gross; t.disc += dAmt; t.taxable += taxable; t.gst += gst;
            if (gst > 0) {
                t.byRate[rate] = t.byRate[rate] || {taxable: 0, gst: 0};
                t.byRate[rate].taxable += taxable; t.byRate[rate].gst += gst;
            }
        });
        $ed.find('.js-li-t-sub').text(money(r2(t.sub)));
        $ed.find('.js-li-t-disc').text('−' + money(r2(t.disc)));
        $ed.find('.js-li-t-disc-row').toggleClass('d-none', t.disc <= 0);
        $ed.find('.js-li-t-taxable').text(money(r2(t.taxable)));
        var rows = Object.keys(t.byRate).sort(function (a, b) { return a - b; }).map(function (rate) {
            var g = r2(t.byRate[rate].gst);
            if (mode === TAX_INTRA) {
                return '<tr><th>CGST @' + (rate / 2) + '%</th><td class="num">' + money(r2(g / 2)) + '</td></tr>' +
                       '<tr><th>SGST @' + (rate / 2) + '%</th><td class="num">' + money(r2(g - r2(g / 2))) + '</td></tr>';
            }
            return '<tr><th>IGST @' + rate + '%</th><td class="num">' + money(g) + '</td></tr>';
        });
        if (mode === TAX_NONE) { rows = ['<tr><th>GST</th><td class="num text-muted">Not applicable</td></tr>']; }
        $ed.find('.js-li-t-gst').html(rows.join(''));
        var grand = r2(t.taxable + t.gst), rounded = Math.round(grand);
        $ed.find('.js-li-t-grand').text(money(rounded, 0));
        var target = $ed.data('total-target');
        if (target) {
            var $t = $(target);
            var hasLines = t.sub > 0;
            $t.prop('readonly', hasLines).toggleClass('li-auto', hasLines);
            if (hasLines) { $t.val(rounded).trigger('change'); }
        }
    }

    function addRow($ed, focus) {
        var idx = parseInt($ed.attr('data-next') || $ed.find('[data-line]').length, 10);
        $ed.attr('data-next', idx + 1);
        var html = $ed.find('template[data-line-template]').html().replace(/\[999999\]/g, '[' + idx + ']');
        var $row = $(html).appendTo($ed.find('[data-lines]'));
        initProduct($row, $ed);
        initPickers($row);
        recalc($ed);
        if (focus && $.fn.select2) { $row.find('.js-li-product').select2('open'); }
        return $row;
    }

    function init($ed) {
        if ($ed.data('li-ready')) { return; }
        $ed.data('li-ready', true);
        $ed.attr('data-next', $ed.find('[data-line]').length);
        $ed.find('[data-line]').each(function () {
            var $r = $(this);
            if ($r.attr('data-stock')) { try { $r.data('stockInfo', JSON.parse($r.attr('data-stock'))); } catch (e) { /* ignore */ } }
            $r.data('unit', $r.find('.js-li-unit').val() || '');
            limitUnits($r, $ed);
            initProduct($r, $ed); initPickers($r); stepFor($r, $ed); stockNote($r);
        });
        $ed.on('input change', '.js-li-qty', function () { stockNote($(this).closest('[data-line]')); });
        $ed.on('input change', '.js-li-qty, .js-li-price, .js-li-disc, .js-li-gst', function () { recalc($ed); });
        $ed.on('change', '.js-li-unit', function () { var $r = $(this).closest('[data-line]'); convertPrice($r, $ed); limitUnits($r, $ed); stepFor($r, $ed); recalc($ed); stockNote($r); });
        $ed.on('click', '.js-li-add', function () { addRow($ed, true); });
        $ed.on('click', '.js-li-remove', function () {
            var $rows = $ed.find('[data-line]');
            var $row = $(this).closest('[data-line]');
            if ($rows.length === 1) {   // keep one (empty) row — reset every field, not just the inputs
                $row.find('input').val('');
                $row.find('.js-li-product').val(null).trigger('change');
                $row.find('.js-li-unit').val('').trigger('change.select2');
                $row.find('.js-li-gst').val('18').trigger('change.select2');
                $row.removeData('stockInfo').removeAttr('data-stock').data('unit', '');
                limitUnits($row, $ed);
                stockNote($row);
                stepFor($row, $ed);
            } else {
                $row.remove();
            }
            recalc($ed);
        });
        // Enter in the last row's price adds a new row instead of submitting the form.
        $ed.on('keydown', 'input', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if ($(this).closest('[data-line]').is(':last-child')) { addRow($ed, true); }
            }
        });
        var sel = $ed.data('tax-mode-input');
        if (sel) { $(document).on('change', sel, function () { recalc($ed); }); }
        recalc($ed);
    }

    $(function () { $('[data-line-items]').each(function () { init($(this)); }); });
    window.LineItemsEditor = {init: function (el) { init($(el)); }};
})(jQuery);
