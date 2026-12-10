/**
 * Reviews module (admin side, from ReviewHub assets/app.js):
 *  - copy buttons            [data-rv-copy="#input"]
 *  - QR code + download      #rv-qr (needs qrcodejs), #rv-branch, #rv-qr-download
 *  - monthly chart           #rv-trend (needs Chart.js) with window.RV_TREND
 *  - "Ask for a review"      [data-rv-request] buttons (client page, invoice page) → personal link popup
 */
(function () {
    'use strict';

    function copyText(text, done, input) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, function () { if (input) { input.select(); } });
        } else {
            var t = input || document.createElement('textarea');
            if (!input) { t.value = text; t.style.cssText = 'position:fixed;top:0;opacity:0'; document.body.appendChild(t); }
            t.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
            if (!input) { document.body.removeChild(t); }
        }
    }

    // ── copy buttons ──
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-rv-copy]');
        if (!btn) { return; }
        var input = document.querySelector(btn.getAttribute('data-rv-copy'));
        if (!input) { return; }
        copyText(input.value, function () {
            var html = btn.innerHTML; btn.innerHTML = '<i class="fas fa-check me-1"></i>Copied';
            setTimeout(function () { btn.innerHTML = html; }, 1500);
        }, input);
    });

    // ── QR code ──
    var qrBox = document.getElementById('rv-qr');
    if (qrBox && window.QRCode) {
        var base = qrBox.getAttribute('data-link');
        var branch = document.getElementById('rv-branch');
        var link = document.getElementById('rv-link');
        var draw = function () {
            var b = branch && branch.value.trim().toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '');
            var url = b ? base + (base.indexOf('?') === -1 ? '?' : '&') + 'b=' + encodeURIComponent(b) : base;
            if (link) { link.value = url; }
            qrBox.innerHTML = '';
            new QRCode(qrBox, {text: url, width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M});
        };
        draw();
        if (branch) { branch.addEventListener('input', draw); }
        var dl = document.getElementById('rv-qr-download');
        if (dl) {
            dl.addEventListener('click', function () {
                var src = qrBox.querySelector('canvas');
                if (!src) { return; }
                var pad = 24, c = document.createElement('canvas'); // white border so printed codes scan reliably
                c.width = src.width + pad * 2; c.height = src.height + pad * 2;
                var ctx = c.getContext('2d');
                ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
                ctx.drawImage(src, pad, pad);
                var a = document.createElement('a');
                a.href = c.toDataURL('image/png');
                a.download = 'review-qr' + (branch && branch.value.trim() ? '-' + branch.value.trim().replace(/[^a-z0-9-]+/gi, '-') : '') + '.png';
                document.body.appendChild(a); a.click(); a.remove();
            });
        }
    }

    // ── monthly chart ──
    var cv = document.getElementById('rv-trend');
    if (cv && window.Chart && window.RV_TREND) {
        var css = getComputedStyle(document.documentElement);
        var main = css.getPropertyValue('--gd-primary').trim() || '#7366ff';
        var low = css.getPropertyValue('--gd-danger').trim() || '#f2474b';
        var T = window.RV_TREND;
        new Chart(cv, {
            data: {
                labels: T.labels,
                datasets: [
                    {type: 'bar', label: '4–5 stars', data: T.high, backgroundColor: main, stack: 's', yAxisID: 'y', borderRadius: 3, maxBarThickness: 28},
                    {type: 'bar', label: '1–3 stars', data: T.low, backgroundColor: low, stack: 's', yAxisID: 'y', borderRadius: 3, maxBarThickness: 28},
                    {type: 'line', label: 'Avg rating', data: T.avg, borderColor: '#8a8fa6', backgroundColor: '#8a8fa6', yAxisID: 'y2', tension: .3, spanGaps: true, pointRadius: 3, borderWidth: 2}
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: {mode: 'index', intersect: false},
                plugins: {legend: {position: 'bottom', labels: {boxWidth: 12}}},
                scales: {
                    x: {stacked: true, grid: {display: false}},
                    y: {stacked: true, beginAtZero: true, ticks: {precision: 0}, grid: {color: 'rgba(0,0,36,.07)'}, title: {display: true, text: 'Reviews'}},
                    y2: {position: 'right', min: 1, max: 5, grid: {display: false}, title: {display: true, text: 'Avg rating'}}
                }
            }
        });
    }

    // ── "Ask for a review": personal link for a client (optionally an invoice) ──
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-rv-request]');
        if (!btn || !window.Swal) { return; }
        e.preventDefault();
        var body = new URLSearchParams();
        var csrfParam = document.querySelector('meta[name="csrf-param"]'), csrfToken = document.querySelector('meta[name="csrf-token"]');
        if (csrfParam && csrfToken) { body.append(csrfParam.content, csrfToken.content); }
        body.append('client_id', btn.getAttribute('data-client') || '');
        if (btn.getAttribute('data-invoice')) { body.append('invoice_id', btn.getAttribute('data-invoice')); }
        body.append('channel', 'whatsapp');
        btn.disabled = true;
        fetch(btn.getAttribute('data-rv-request'), {method: 'POST', body: body, credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) { Swal.fire({icon: 'warning', title: 'Not sent', text: d.error || 'Try again.'}); return; }
                var esc = function (s) { var x = document.createElement('div'); x.textContent = s; return x.innerHTML; };
                Swal.fire({
                    title: 'Ask for a review',
                    html: '<p class="small text-muted mb-2">A personal link — the review is linked back to this client.</p>'
                        + '<textarea id="rv-msg" class="form-control form-control-sm mb-2" rows="4" readonly>' + esc(d.message) + '</textarea>'
                        + (d.opened ? '<p class="small text-success mb-0"><i class="fas fa-eye me-1"></i>The client has already opened this link.</p>' : ''),
                    showCancelButton: true, showDenyButton: true,
                    confirmButtonText: '<i class="fab fa-whatsapp me-1"></i>Send on WhatsApp',
                    denyButtonText: '<i class="fas fa-copy me-1"></i>Copy message',
                    cancelButtonText: 'Close',
                    customClass: {denyButton: 'swal2-styled swal2-deny'}
                }).then(function (r) {
                    if (r.isConfirmed) { window.open(d.whatsapp, '_blank', 'noopener'); }
                    else if (r.isDenied) { copyText(d.message, function () { Swal.fire({toast: true, position: 'top-end', icon: 'success', title: 'Message copied', timer: 1800, showConfirmButton: false}); }); }
                });
            })
            .catch(function () { Swal.fire({icon: 'error', title: 'No connection', text: 'Please try again.'}); })
            .then(function () { btn.disabled = false; });
    });
})();
