/**
 * Header attendance clock (views/_ui/_attendance_clock.php).
 *
 * Draws the status chip, the action buttons and today's timeline from the state
 * AttendanceClock::state() returns. Timers tick locally every second (offset by the
 * server clock) and re-sync with attendance/clock every minute and when the tab
 * becomes visible again. Actions POST to attendance/check-in | break-start |
 * break-end | check-out and get the fresh state back.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-attendance-clock]');
    if (!root) { return; }

    var chip = root.querySelector('.ac-chip'),
        timerEl = root.querySelector('.ac-timer'),
        labelEl = root.querySelector('.ac-chip-label'),
        actions = root.querySelector('.ac-actions'),
        panel = root.querySelector('.ac-panel');

    var state = JSON.parse(root.dataset.state || '{}');
    var syncedAt = Date.now();      // when `state` was received (local clock)
    var skew = 0;                   // server − local, seconds
    var busy = false;

    function setState(s) {
        state = s;
        syncedAt = Date.now();
        skew = (s.serverNow || Math.floor(syncedAt / 1000)) - Math.floor(syncedAt / 1000);
        render();
    }

    function since() { return Math.max(0, Math.floor((Date.now() - syncedAt) / 1000)); }
    function nowServer() { return Math.floor(Date.now() / 1000) + skew; }
    function worked() { return state.workedSecs + (state.state === 'working' ? since() : 0); }
    function breakTotal() { return state.breakSecs + (state.state === 'break' ? since() : 0); }

    function dur(secs, withSeconds) {
        secs = Math.max(0, Math.floor(secs));
        var h = Math.floor(secs / 3600), m = Math.floor((secs % 3600) / 60), s = secs % 60;
        if (withSeconds) { return (h ? h + ':' : '') + (h ? String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0'); }
        return h ? h + 'h ' + String(m).padStart(2, '0') + 'm' : m + 'm';
    }
    // "2h 14m 05s" — the running working timer in the chip.
    function hms(secs) {
        secs = Math.max(0, Math.floor(secs));
        var h = Math.floor(secs / 3600), m = Math.floor((secs % 3600) / 60), s = secs % 60;
        return h + 'h ' + String(m).padStart(2, '0') + 'm ' + String(s).padStart(2, '0') + 's';
    }
    function clock(ts) {
        if (!ts) { return '—'; }
        return new Date(ts * 1000).toLocaleTimeString('en-IN', {hour: 'numeric', minute: '2-digit', hour12: true});
    }
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    // ── Chip + buttons ───────────────────────────────────────────────────────
    function render() {
        root.dataset.acState = state.state;
        var btn = function (action, icon, text, cls, title) {
            return '<button type="button" class="ac-btn ' + cls + '" data-ac-action="' + action + '" title="' + esc(title || text) + '">' +
                '<i class="fas ' + icon + '"></i><span class="ac-btn-text">' + esc(text) + '</span></button>';
        };
        var html = '';
        switch (state.state) {
            case 'none':
                labelEl.textContent = 'Not checked in';
                html = btn('check-in', 'fa-right-to-bracket', 'Check in', 'ac-btn-go');
                break;
            case 'working':
                labelEl.textContent = 'Working';
                html = btn('break-start', 'fa-mug-hot', 'Break', 'ac-btn-soft', 'Start a break') +
                       btn('check-out', 'fa-right-from-bracket', 'Check out', 'ac-btn-out');
                break;
            case 'break':
                labelEl.textContent = 'On break';
                html = btn('break-end', 'fa-play', 'End break', 'ac-btn-go', 'End the break and resume work') +
                       btn('check-out', 'fa-right-from-bracket', 'Check out', 'ac-btn-out');
                break;
            default:
                labelEl.textContent = 'Done for today';
        }
        actions.innerHTML = html;
        tick();
        renderPanel();
    }

    function tick() {
        chip.removeAttribute('title');
        if (state.state === 'working') {
            timerEl.textContent = hms(worked());
        } else if (state.state === 'break') {
            // Today's total break time — earlier breaks + the one running now.
            timerEl.textContent = hms(breakTotal());
            chip.title = 'This break ' + dur(nowServer() - (state.breakStart || nowServer())) + ' · breaks today ' + dur(breakTotal());
        } else if (state.state === 'done') {
            timerEl.textContent = dur(state.workedSecs);
        } else {
            timerEl.textContent = '';
        }
        if (panel.classList.contains('show')) { updatePanelNumbers(); }
    }

    // ── Today panel ──────────────────────────────────────────────────────────
    function renderPanel() {
        var s = state, rows = '';
        (s.breaks || []).forEach(function (b, i) {
            var running = !b.end && s.state === 'break';
            var secs = running ? nowServer() - b.start : b.secs;
            rows += '<li class="' + (running ? 'is-live' : '') + '"><span class="ac-tl-dot"></span>' +
                '<span>Break ' + (i + 1) + ' · ' + clock(b.start) + ' – ' + (running ? 'now' : clock(b.end)) + '</span>' +
                '<span class="ac-tl-dur"' + (running ? ' data-ac-live-break' : '') + '>' + dur(secs) + '</span></li>';
        });
        var dateLabel = new Date(nowServer() * 1000).toLocaleDateString('en-IN', {weekday: 'long', day: 'numeric', month: 'short'});
        var hint = {
            none: 'Check in when you start work. Breaks pause your working time.',
            working: 'Take a break whenever you step away — it pauses your working time.',
            'break': 'Your working time is paused. End the break when you are back.',
            done: 'You have checked out for today. See you tomorrow!'
        }[s.state] || '';

        panel.innerHTML =
            '<div class="ac-p-head"><div><div class="ac-p-title">Today</div><div class="ac-p-sub">' + esc(dateLabel) + '</div></div>' +
                '<span class="ac-p-badge">' + esc(labelEl.textContent) + '</span></div>' +
            '<div class="ac-p-times">' +
                '<div><span>Check-in</span><strong>' + clock(s.checkIn) + '</strong></div>' +
                '<div><span>Check-out</span><strong>' + clock(s.checkOut) + '</strong></div>' +
            '</div>' +
            '<div class="ac-meter"><div class="ac-meter-top"><span>Worked</span><strong data-ac-worked></strong></div>' +
                '<div class="ac-bar"><i data-ac-worked-bar></i></div><div class="ac-meter-note" data-ac-worked-note></div></div>' +
            '<div class="ac-meter"><div class="ac-meter-top"><span>Breaks</span><strong data-ac-break></strong></div>' +
                '<div class="ac-bar ac-bar-break"><i data-ac-break-bar></i></div><div class="ac-meter-note" data-ac-break-note></div></div>' +
            (rows ? '<ul class="ac-timeline">' + rows + '</ul>' : '') +
            '<p class="ac-p-hint">' + esc(hint) + '</p>' +
            '<a class="ac-p-link" href="' + esc(root.dataset.urlHistory) + '">My attendance history <i class="fas fa-arrow-right"></i></a>';
        updatePanelNumbers();
    }

    function updatePanelNumbers() {
        var w = worked(), b = breakTotal(), full = state.fullDaySecs || 28800, allow = state.breakAllowance || 0;
        var set = function (sel, v) { var el = panel.querySelector(sel); if (el) { el.textContent = v; } };
        set('[data-ac-worked]', dur(w));
        set('[data-ac-break]', dur(b));
        var wb = panel.querySelector('[data-ac-worked-bar]');
        if (wb) { wb.style.width = Math.min(100, w / full * 100) + '%'; }
        set('[data-ac-worked-note]', state.state === 'none' ? 'Full day is ' + dur(full) + ' of work' :
            (w >= full ? 'Full day reached' : dur(full - w) + ' to a full day (' + dur(full) + ')'));
        var bb = panel.querySelector('[data-ac-break-bar]');
        if (bb) {
            bb.style.width = (allow ? Math.min(100, b / allow * 100) : (b ? 100 : 0)) + '%';
            bb.parentNode.classList.toggle('is-over', allow > 0 && b > allow);
        }
        set('[data-ac-break-note]', allow ? (b > allow ? dur(b - allow) + ' over the ' + dur(allow) + ' break allowance' : dur(allow - b) + ' of ' + dur(allow) + ' break allowance left') : '');
        var live = panel.querySelector('[data-ac-live-break]');
        if (live && state.breakStart) { live.textContent = dur(nowServer() - state.breakStart); }
    }

    // ── Actions ──────────────────────────────────────────────────────────────
    function csrf() {
        var p = document.querySelector('meta[name="csrf-param"]'), t = document.querySelector('meta[name="csrf-token"]');
        return p && t ? [p.content, t.content] : null;
    }

    function toast(ok, msg) {
        if (window.Swal) {
            Swal.fire({toast: true, position: 'top-end', icon: ok ? 'success' : 'warning', title: msg, showConfirmButton: false, timer: 3200, timerProgressBar: true});
        } else if (!ok) {
            alert(msg);
        }
    }

    function post(action) {
        if (busy) { return; }
        busy = true;
        root.classList.add('is-busy');
        var url = root.dataset['url' + action.replace(/(^|-)(\w)/g, function (m, d, c) { return c.toUpperCase(); })];
        var body = new URLSearchParams();
        var c = csrf();
        if (c) { body.append(c[0], c[1]); }
        fetch(url, {method: 'POST', body: body, credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (res) {
                if (res.state) { setState(res.state); }
                toast(res.ok, res.message);
            })
            .catch(function () { toast(false, 'Could not reach the server. Please try again.'); sync(); })
            .finally(function () { busy = false; root.classList.remove('is-busy'); });
    }

    function confirmCheckOut() {
        var msg = 'You have worked ' + dur(worked()) + ' today' + (state.state === 'break' ? ' — your break will end now' : '') + '. You cannot check in again today.';
        if (!window.Swal) { if (confirm('Check out for today?\n\n' + msg)) { post('check-out'); } return; }
        Swal.fire({
            icon: 'question', title: 'Check out for today?', text: msg,
            showCancelButton: true, confirmButtonText: 'Yes, check out', cancelButtonText: 'Not yet',
            confirmButtonColor: '#dc2626', reverseButtons: true
        }).then(function (r) { if (r.isConfirmed) { post('check-out'); } });
    }

    actions.addEventListener('click', function (e) {
        var b = e.target.closest('[data-ac-action]');
        if (!b) { return; }
        var action = b.dataset.acAction;
        if (action === 'check-out') { confirmCheckOut(); } else { post(action); }
    });
    chip.addEventListener('click', function () { setTimeout(updatePanelNumbers, 0); });

    // ── Keep in sync ─────────────────────────────────────────────────────────
    function sync() {
        fetch(root.dataset.urlState, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (res) { if (res && res.ok && res.state && !busy) { setState(res.state); } })
            .catch(function () {});
    }
    setInterval(tick, 1000);
    setInterval(sync, 60000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { sync(); } });

    setState(state);
})();
