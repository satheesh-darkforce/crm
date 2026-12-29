/**
 * Dashboard charts (site/_gd-charts.php). Data: window.GD_CHARTS = {data: {key: …}, url}.
 * Colours: validated categorical slots in fixed order, a 4-step blue ramp for ordered
 * buckets, grey only for "New / Lost / Not set", status colours only for stock state.
 */
(function () {
    'use strict';
    var CFG = window.GD_CHARTS;
    if (!CFG || !window.Chart) { return; }

    var C = {
        blue: '#257de0', orange: '#f47230', aqua: '#00b894', yellow: '#f2a600', magenta: '#ee7fac', green: '#008a17',
        red: '#ec4647', grey: '#9aa3ad',
        slots: ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17'],
        ramp: ['#84b9f3', '#338ced', '#1b64be', '#0e3d7e'],
        status: { good: '#0aac23', warning: '#fbb315', critical: '#dc3c3d' },
        text: '#334155', muted: '#64748b', grid: '#eef0f4', surface: '#ffffff'
    };
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;
    Chart.defaults.color = C.muted;

    // ── formatting ──
    var inr = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 });
    function money(v) { return '₹' + inr.format(Math.round(v || 0)); }
    function short(v) {                      // ₹1.2L / ₹3.4Cr / ₹12K for axes and labels
        var a = Math.abs(v || 0);
        if (a >= 1e7) { return '₹' + trim(v / 1e7) + 'Cr'; }
        if (a >= 1e5) { return '₹' + trim(v / 1e5) + 'L'; }
        if (a >= 1e3) { return '₹' + trim(v / 1e3) + 'K'; }
        return '₹' + Math.round(v || 0);
    }
    // Axis ticks share one unit, picked from the largest tick (no ₹1L next to ₹50K).
    function axisMoney(v) {
        var m = Math.abs(this.max || v), u = m >= 1e7 ? [1e7, 'Cr'] : m >= 1e5 ? [1e5, 'L'] : m >= 1e3 ? [1e3, 'K'] : [1, ''];
        return '₹' + trim(v / u[0]) + u[1];
    }
    function trim(n) { return (Math.round(n * 10) / 10).toString(); }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function sum(a) { return a.reduce(function (t, v) { return t + (+v || 0); }, 0); }
    function pct(v, t) { return t ? Math.round(v / t * 100) + '%' : '0%'; }

    var tooltip = {
        backgroundColor: '#1f2933', titleColor: '#fff', bodyColor: '#e5e7eb', padding: 10, cornerRadius: 6,
        boxPadding: 4, usePointStyle: true
    };
    var axisY = function (fmt) {
        return { beginAtZero: true, grid: { color: C.grid, drawTicks: false }, border: { display: false },
            ticks: { padding: 6, maxTicksLimit: 6, callback: fmt || function (v) { return Number.isInteger(v) ? v : ''; } } };
    };
    var axisX = { grid: { display: false }, border: { color: '#d9dde3' }, ticks: { padding: 4, autoSkipPadding: 10, maxRotation: 0 } };

    // Value at the end of each bar (single-series bars only, so labels stay sparse).
    var endLabels = {
        id: 'gdEndLabels',
        afterDatasetsDraw: function (chart, args, opts) {
            if (!opts || !opts.format) { return; }
            var ctx = chart.ctx, horiz = chart.options.indexAxis === 'y';
            ctx.save();
            ctx.font = '600 11px ' + Chart.defaults.font.family;
            ctx.fillStyle = C.text;
            chart.getDatasetMeta(0).data.forEach(function (bar, i) {
                var v = chart.data.datasets[0].data[i];
                if (!v) { return; }
                var t = opts.format(v, i);
                if (horiz) { ctx.textAlign = 'left'; ctx.textBaseline = 'middle'; ctx.fillText(t, bar.x + 6, bar.y); }
                else { ctx.textAlign = 'center'; ctx.textBaseline = 'bottom'; ctx.fillText(t, bar.x, bar.y - 4); }
            });
            ctx.restore();
        }
    };
    // Total in the middle of a donut.
    var centreText = {
        id: 'gdCentre',
        afterDraw: function (chart, args, opts) {
            if (!opts || opts.text == null) { return; }
            var a = chart.chartArea, x = (a.left + a.right) / 2, y = (a.top + a.bottom) / 2, ctx = chart.ctx;
            ctx.save();
            ctx.textAlign = 'center';
            ctx.fillStyle = '#0f172a'; ctx.font = '700 22px ' + Chart.defaults.font.family; ctx.textBaseline = 'bottom';
            ctx.fillText(opts.text, x, y + 4);
            ctx.fillStyle = C.muted; ctx.font = '12px ' + Chart.defaults.font.family; ctx.textBaseline = 'top';
            ctx.fillText(opts.sub || '', x, y + 6);
            ctx.restore();
        }
    };

    // ── card helpers ──
    function card(key) { return document.querySelector('.gd-chart[data-chart="' + key + '"]'); }
    function part(el, name) { return el.querySelector('[data-' + name + ']'); }
    function empty(el, isEmpty) {
        part(el, 'body').classList.toggle('d-none', isEmpty);
        part(el, 'empty').classList.toggle('d-none', !isEmpty);
        if (isEmpty) { part(el, 'table').classList.add('d-none'); }
    }
    function table(el, head, rows, foot) {
        var h = '<div class="table-responsive"><table><thead><tr>' + head.map(function (c, i) {
            return '<th' + (i ? ' class="n"' : '') + '>' + esc(c) + '</th>'; }).join('') + '</tr></thead><tbody>';
        rows.forEach(function (r) { h += '<tr>' + r.map(function (c, i) { return '<td' + (i ? ' class="n"' : '') + '>' + esc(c) + '</td>'; }).join('') + '</tr>'; });
        h += '</tbody>' + (foot ? '<tfoot><tr>' + foot.map(function (c, i) { return '<td' + (i ? ' class="n"' : '') + '>' + esc(c) + '</td>'; }).join('') + '</tr></tfoot>' : '') + '</table></div>';
        part(el, 'table').innerHTML = h;
    }
    function summary(el, parts) {
        part(el, 'summary').innerHTML = parts.map(function (p) { return '<span><b>' + esc(p[0]) + '</b>' + esc(p[1]) + '</span>'; }).join('');
    }
    var charts = {};
    function draw(key, el, config) {
        if (charts[key]) { charts[key].destroy(); }
        charts[key] = new Chart(el.querySelector('canvas'), config);
    }

    // ── donut (parts of a whole): HTML legend lists name, count and share ──
    function donut(key, items, colours, opts) {
        var el = card(key); if (!el) { return; }
        el.dataset.type = 'donut';
        var total = sum(items.map(function (i) { return i.value; }));
        var fmt = opts.money ? money : function (v) { return inr.format(v); };
        empty(el, total === 0);
        if (!total) { return; }
        draw(key, el, {
            type: 'doughnut',
            data: { labels: items.map(function (i) { return i.label; }),
                datasets: [{ data: items.map(function (i) { return i.value; }), backgroundColor: colours,
                    borderColor: C.surface, borderWidth: 2, hoverOffset: 6 }] },
            options: { maintainAspectRatio: false, cutout: '64%', layout: { padding: 6 },
                plugins: { legend: { display: false }, gdCentre: { text: opts.money ? short(total) : inr.format(total), sub: opts.unit },
                    tooltip: Object.assign({}, tooltip, { callbacks: { label: function (c) {
                        return ' ' + c.label + ': ' + fmt(c.raw) + ' (' + pct(c.raw, total) + ')'; } } }) },
                onClick: function (e, els) { var it = els.length && items[els[0].index]; if (it && it.url) { location.href = it.url; } },
                onHover: function (e, els) { e.native.target.style.cursor = els.length && items[els[0].index].url ? 'pointer' : 'default'; } },
            plugins: [centreText]
        });
        var leg = '<ul class="gd-leg">';
        items.forEach(function (it, i) {
            var name = (it.status ? '<i class="fas ' + ({ good: 'fa-circle-check', warning: 'fa-triangle-exclamation', critical: 'fa-circle-xmark' })[it.status]
                + ' st" style="color:' + colours[i] + '"></i>' : '') + esc(it.label);
            leg += '<li' + (it.value ? '' : ' class="is-zero"') + '><span class="sw" style="background:' + colours[i] + '"></span>'
                + (it.url ? '<a class="nm" href="' + esc(it.url) + '">' + name + '</a>' : '<span class="nm">' + name + '</span>')
                + '<span class="vl">' + fmt(it.value) + '</span><span class="pc">' + pct(it.value, total) + '</span></li>';
        });
        part(el, 'legend').innerHTML = leg + '</ul>';
        table(el, ['Name', opts.money ? 'Amount' : opts.unit, 'Share'], items.map(function (i) { return [i.label, fmt(i.value), pct(i.value, total)]; }),
            ['Total', fmt(total), '100%']);
    }

    // ── single-series bars (funnel, ageing, top clients) ──
    function bars(key, items, opts) {
        var el = card(key); if (!el) { return; }
        var values = items.map(function (i) { return i.value; });
        empty(el, sum(values) === 0);
        if (!sum(values)) { return; }
        var horiz = !!opts.horizontal, fmt = opts.money ? short : function (v) { return inr.format(v); };
        draw(key, el, {
            type: 'bar',
            data: { labels: items.map(function (i) { return i.label; }),
                datasets: [{ data: values, backgroundColor: opts.colours || C.blue, borderRadius: 4, borderSkipped: 'start',
                    maxBarThickness: horiz ? 26 : 44, categoryPercentage: .7, barPercentage: .9 }] },
            options: { maintainAspectRatio: false, indexAxis: horiz ? 'y' : 'x',
                layout: { padding: horiz ? { right: 56 } : { top: 18 } },
                scales: horiz ? { x: Object.assign(axisY(opts.money ? axisMoney : null), { display: false }), y: { grid: { display: false }, border: { display: false },
                        ticks: { color: C.text, callback: function (v) { var l = this.getLabelForValue(v); return l.length > 22 ? l.slice(0, 21) + '…' : l; } } } }
                    : { x: axisX, y: axisY(opts.money ? axisMoney : null) },
                plugins: { legend: { display: false }, gdEndLabels: { format: function (v, i) { return opts.label ? opts.label(v, i) : fmt(v); } },
                    tooltip: Object.assign({}, tooltip, { callbacks: { label: function (c) { return ' ' + (opts.tip ? opts.tip(c.raw, c.dataIndex) : fmt(c.raw)); } } }) },
                onClick: function (e, els) { var it = els.length && items[els[0].index]; if (it && it.url) { location.href = it.url; } else if (els.length && opts.url) { location.href = opts.url; } },
                onHover: function (e, els) { e.native.target.style.cursor = els.length && (items[els[0].index].url || opts.url) ? 'pointer' : 'default'; } },
            plugins: [endLabels]
        });
        part(el, 'legend').innerHTML = '';
    }

    // ── monthly charts ──
    function payments(p) {
        var el = card('payments'); if (!el) { return; }
        donut('payments', p.items, p.items.map(function (i) { return i.other ? C.grey : C.status[i.status]; }), { unit: 'invoiced', money: true });
        if (!p.count) { part(el, 'summary').innerHTML = ''; part(el, 'legend').innerHTML = ''; part(el, 'table').innerHTML = ''; return; }
        var rate = p.billed ? Math.round(p.items[0].value / p.billed * 100) : 0;
        part(el, 'summary').innerHTML = '<span><b>' + esc(money(p.billed)) + '</b> invoiced</span><span><b>' + rate + '%</b> collected</span>'
            + '<span><a href="' + esc(p.urls.paid) + '"><b>' + p.paid + '</b> paid</a></span>'
            + '<span><a href="' + esc(p.urls.partial) + '"><b>' + p.partial + '</b> partly paid</a></span>'
            + '<span><a href="' + esc(p.urls.unpaid) + '"><b>' + p.unpaid + '</b> unpaid</a></span>';
    }

    function invoiceMonth(d) {
        var el = card('invoiceMonth'); if (!el) { return; }
        var billed = d.rows.map(function (r) { return r.billed; }), got = d.rows.map(function (r) { return r.received; });
        var tb = sum(billed), tr = sum(got), n = sum(d.rows.map(function (r) { return r.count; }));
        summary(el, [[short(tb), ' invoiced'], [short(tr), ' received'], [inr.format(n), n === 1 ? ' invoice' : ' invoices']]);
        empty(el, tb === 0 && tr === 0);
        table(el, ['Month', 'Invoices', 'Invoiced', 'Received'], d.rows.map(function (r) { return [r.label, r.count, money(r.billed), money(r.received)]; }),
            ['Total', n, money(tb), money(tr)]);
        if (tb === 0 && tr === 0) { return; }
        draw('invoiceMonth', el, {
            type: 'bar',
            data: { labels: d.rows.map(function (r) { return r.label; }), datasets: [
                { label: 'Invoiced', data: billed, backgroundColor: C.blue, borderRadius: 4, borderSkipped: 'start', maxBarThickness: 22, categoryPercentage: .72, barPercentage: .92 },
                { label: 'Received', data: got, backgroundColor: C.orange, borderRadius: 4, borderSkipped: 'start', maxBarThickness: 22, categoryPercentage: .72, barPercentage: .92 }
            ] },
            options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                scales: { x: axisX, y: axisY(axisMoney) },
                plugins: { legend: { display: false }, tooltip: Object.assign({}, tooltip, { callbacks: {
                    label: function (c) { return ' ' + c.dataset.label + ': ' + money(c.raw); },
                    afterBody: function (it) { var r = d.rows[it[0].dataIndex]; return r.count ? [r.count + (r.count === 1 ? ' invoice' : ' invoices')] : []; } } }) } }
        });
        part(el, 'legend').innerHTML = '';
        keys(el, [['Invoiced', C.blue], ['Received', C.orange]]);
    }

    function quoteMonth(d, measure) {
        var el = card('quoteMonth'); if (!el) { return; }
        var isVal = measure !== 'count', f = isVal ? money : function (v) { return inr.format(v); };
        var pick = function (k) { return d.rows.map(function (r) { return r[isVal ? k + 'Value' : k]; }); };
        var won = pick('won'), open = pick('open'), lost = pick('lost');
        var tw = sum(won), to = sum(open), tl = sum(lost), all = tw + to + tl;
        var nAll = sum(d.rows.map(function (r) { return r.won + r.open + r.lost; })), nWon = sum(d.rows.map(function (r) { return r.won; }));
        var decided = nWon + sum(d.rows.map(function (r) { return r.lost; }));
        summary(el, [[isVal ? short(all) : inr.format(all), isVal ? ' quoted' : ' quotations'], [isVal ? short(tw) : inr.format(tw), ' won'],
            [decided ? Math.round(nWon / decided * 100) + '%' : '—', ' win rate']]);
        empty(el, all === 0);
        table(el, ['Month', 'Won', 'Open', 'Lost', 'Total'], d.rows.map(function (r, i) { return [r.label, f(won[i]), f(open[i]), f(lost[i]), f(won[i] + open[i] + lost[i])]; }),
            ['Total', f(tw), f(to), f(tl), f(all)]);
        if (!all) { return; }
        var stackOf = [won, open, lost];
        var ds = function (label, data, colour, idx) {
            return { label: label, data: data, backgroundColor: colour, borderColor: C.surface, borderWidth: { top: 2 }, borderSkipped: 'start',
                // round only the top-most non-empty segment of each month
                borderRadius: function (c) { for (var j = stackOf.length - 1; j > idx; j--) { if (stackOf[j][c.dataIndex]) { return 0; } } return 4; },
                maxBarThickness: 30, categoryPercentage: .7, barPercentage: .9, stack: 'q' };
        };
        draw('quoteMonth', el, {
            type: 'bar',
            data: { labels: d.rows.map(function (r) { return r.label; }), datasets: [ds('Won', won, C.blue, 0), ds('Open', open, C.orange, 1), ds('Lost', lost, C.grey, 2)] },
            options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                scales: { x: Object.assign({ stacked: true }, axisX), y: Object.assign({ stacked: true }, axisY(isVal ? axisMoney : null)) },
                plugins: { legend: { display: false }, tooltip: Object.assign({}, tooltip, { callbacks: {
                    label: function (c) { return ' ' + c.dataset.label + ': ' + f(c.raw); },
                    footer: function (it) { var i = it[0].dataIndex; return 'Total: ' + f(won[i] + open[i] + lost[i]); } } }) } }
        });
        keys(el, [['Won', C.blue], ['Open', C.orange], ['Lost', C.grey]]);
    }

    function keys(el, list) {
        part(el, 'legend').innerHTML = '';
        var box = part(el, 'summary');
        var k = el.querySelector('.gd-keys') || document.createElement('div');
        k.className = 'gd-keys';
        k.innerHTML = list.map(function (l) { return '<span><i style="background:' + l[1] + '"></i>' + esc(l[0]) + '</span>'; }).join('');
        box.parentNode.insertBefore(k, box.nextSibling);
    }

    // ── month-range filter ──
    function fy(offset) {                     // Indian financial year: April to March
        var now = new Date(), y = now.getFullYear() - (now.getMonth() < 3 ? 1 : 0) - offset;
        var end = offset ? (y + 1) + '-03' : ym(now);
        return [y + '-04', end];
    }
    function ym(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0'); }
    function back(n) { var d = new Date(); d.setDate(1); d.setMonth(d.getMonth() - (n - 1)); return [ym(d), ym(new Date())]; }

    function wireMonthly(key, render) {
        var el = card(key); if (!el) { return; }
        var from = part(el, 'from'), to = part(el, 'to'), preset = part(el, 'preset'), seq = 0;
        var measure = 'value';
        var current = CFG.data[key];
        function load() {
            if (!from.value || !to.value) { return; }
            var mine = ++seq;
            el.classList.add('is-loading');
            fetch(CFG.url + (CFG.url.indexOf('?') < 0 ? '?' : '&') + 'chart=' + key + '&from=' + encodeURIComponent(from.value) + '&to=' + encodeURIComponent(to.value),
                { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
                .then(function (d) {
                    if (mine !== seq) { return; }
                    current = d; from.value = d.from; to.value = d.to;   // the server may swap or shorten the range
                    render(d, measure);
                })
                .catch(function () { if (mine === seq) { part(el, 'summary').textContent = 'Could not load the chart. Please try again.'; } })
                .then(function () { if (mine === seq) { el.classList.remove('is-loading'); } });
        }
        preset.addEventListener('change', function () {
            var r = { '1': back(1), '3': back(3), '6': back(6), '12': back(12), fy: fy(0), lfy: fy(1) }[preset.value];
            if (r) { from.value = r[0]; to.value = r[1]; load(); }
        });
        [from, to].forEach(function (i) { i.addEventListener('change', function () { preset.value = 'custom'; load(); }); });
        el.querySelectorAll('[data-measure]').forEach(function (b) {
            b.addEventListener('click', function () {
                measure = b.dataset.measure;
                el.querySelectorAll('[data-measure]').forEach(function (x) { x.classList.toggle('active', x === b); });
                render(current, measure);
            });
        });
        render(current, measure);
    }

    // ── table toggle (every chart) ──
    document.querySelectorAll('.gd-chart [data-table-toggle]').forEach(function (b) {
        b.addEventListener('click', function () {
            var el = b.closest('.gd-chart'), t = part(el, 'table');
            if (!t.innerHTML || !part(el, 'empty').classList.contains('d-none')) { return; }
            var show = t.classList.contains('d-none');
            t.classList.toggle('d-none', !show);
            part(el, 'body').classList.toggle('d-none', show);
            var k = el.querySelector('.gd-keys'); if (k) { k.classList.toggle('d-none', show); }
            b.classList.toggle('active', show);
            b.setAttribute('aria-pressed', show ? 'true' : 'false');
            b.title = show ? 'Show the chart' : 'Show the numbers as a table';
        });
    });

    // ── build ──
    var D = CFG.data;
    if (D.leadTemp) { donut('leadTemp', D.leadTemp.items, [C.grey, C.blue, C.yellow, C.red], { unit: 'Leads' }); }
    if (D.projectStage) {
        var ps = D.projectStage.items;
        donut('projectStage', ps.map(function (i) { return Object.assign({ url: D.projectStage.url }, i); }),
            ps.map(function (i, n) { return i.other ? C.grey : C.slots[n % C.slots.length]; }), { unit: 'Projects' });
    }
    if (D.stock) { donut('stock', D.stock.items, D.stock.items.map(function (i) { return C.status[i.status]; }), { unit: 'Products' }); }
    if (D.payments) { wireMonthly('payments', payments); }
    if (D.invoiceMonth) { wireMonthly('invoiceMonth', invoiceMonth); }
    if (D.quoteMonth) { wireMonthly('quoteMonth', quoteMonth); }
    if (D.funnel) {
        // Step-to-step rate, shown only when it is a true share (period counts do not always nest:
        // quotations this month may come from older leads).
        var f = D.funnel.items;
        var rate = function (i) { var prev = i ? f[i - 1].value : 0; return i && prev && f[i].value <= prev ? pct(f[i].value, prev) : ''; };
        bars('funnel', f, { horizontal: true, label: function (v, i) { return inr.format(v) + (rate(i) ? '  ·  ' + rate(i) : ''); },
            tip: function (v, i) { return inr.format(v) + (rate(i) ? ' (' + rate(i) + ' of ' + f[i - 1].label.toLowerCase() + ')' : ''); } });
        var fe = card('funnel');
        if (fe) { table(fe, ['Step', 'Count', 'Of previous step'], f.map(function (s, i) { return [s.label, inr.format(s.value), rate(i) || '—']; })); }
    }
    if (D.ageing) {
        var a = D.ageing.items, ta = sum(a.map(function (i) { return i.value; }));
        bars('ageing', a, { money: true, colours: C.ramp, url: D.ageing.url,
            tip: function (v, i) { return money(v) + ' · ' + a[i].count + (a[i].count === 1 ? ' invoice' : ' invoices'); } });
        var ae = card('ageing');
        if (ae) {
            summary(ae, [[short(ta), ' to collect'], [inr.format(sum(a.map(function (i) { return i.count; }))), ' unpaid invoices']]);
            table(ae, ['Age', 'Invoices', 'Amount'], a.map(function (i) { return [i.label, i.count, money(i.value)]; }), ['Total', sum(a.map(function (i) { return i.count; })), money(ta)]);
        }
    }
    if (D.topClients) {
        var t = D.topClients.items;
        bars('topClients', t, { horizontal: true, money: true,
            tip: function (v, i) { return money(v) + ' · ' + t[i].count + (t[i].count === 1 ? ' invoice' : ' invoices'); } });
        var te = card('topClients');
        if (te) { table(te, ['Client', 'Invoices', 'Billed'], t.map(function (i) { return [i.label, i.count, money(i.value)]; })); }
    }
}());
