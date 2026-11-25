/**
 * Top-bar search: results from leads, clients, quotations, invoices and products as you type
 * (site/search). ↑ ↓ to move, Enter to open, Esc to close. Enter with nothing selected submits
 * the form (lead search) as before.
 */
(function () {
    'use strict';
    var form = document.getElementById('gd-search-form');
    var input = document.getElementById('gd-search-input');
    if (!form || !input || !window.fetch) { return; }

    var url = form.getAttribute('data-search-url');
    var box = document.createElement('div');
    box.className = 'gd-search-results';
    box.id = 'gd-search-results';
    box.setAttribute('role', 'listbox');
    box.hidden = true;
    form.appendChild(box);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-controls', box.id);
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-autocomplete', 'list');

    var timer = null, seq = 0, active = -1, links = [];

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function close() { box.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; }
    function open() { box.hidden = false; input.setAttribute('aria-expanded', 'true'); }
    function mark(i) {
        links.forEach(function (a, n) { a.classList.toggle('active', n === i); a.setAttribute('aria-selected', n === i ? 'true' : 'false'); });
        active = i;
        if (links[i]) { links[i].scrollIntoView({block: 'nearest'}); }
    }

    function render(groups, q) {
        if (!groups.length) {
            box.innerHTML = '<div class="gd-sr-empty">No matches for “' + esc(q) + '”.</div>';
        } else {
            box.innerHTML = groups.map(function (g) {
                return '<div class="gd-sr-group"><div class="gd-sr-head"><i class="fas fa-' + esc(g.icon) + '"></i> ' + esc(g.group) + '</div>' +
                    g.items.map(function (it) {
                        return '<a class="gd-sr-item" role="option" href="' + esc(it.url) + '"><span class="gd-sr-title">' + esc(it.title) + '</span>' +
                            (it.sub ? '<span class="gd-sr-sub">' + esc(it.sub) + '</span>' : '') + '</a>';
                    }).join('') + '</div>';
            }).join('');
        }
        links = Array.prototype.slice.call(box.querySelectorAll('.gd-sr-item'));
        active = -1;
        open();
    }

    function search() {
        var q = input.value.trim();
        if (q.length < 2) { close(); return; }
        var mine = ++seq;
        box.classList.add('is-loading');
        fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(q), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.ok ? r.json() : {groups: []}; })
            .then(function (d) { if (mine === seq && input.value.trim() === q) { render(d.groups || [], q); } })
            .catch(function () {})
            .then(function () { box.classList.remove('is-loading'); });
    }

    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 200); });
    input.addEventListener('focus', function () { if (links.length && input.value.trim().length >= 2) { open(); } });
    input.addEventListener('keydown', function (e) {
        if (box.hidden) { return; }
        if (e.key === 'ArrowDown') { e.preventDefault(); mark(Math.min(active + 1, links.length - 1)); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); mark(Math.max(active - 1, 0)); }
        else if (e.key === 'Escape') { close(); }
        else if (e.key === 'Enter' && links[active]) { e.preventDefault(); window.location.href = links[active].href; }
    });
    document.addEventListener('click', function (e) { if (!form.contains(e.target)) { close(); } });
    // Ctrl+K / "/" focuses the search from anywhere (not while typing in a field).
    document.addEventListener('keydown', function (e) {
        var typing = /input|textarea|select/i.test((document.activeElement || {}).tagName || '') || (document.activeElement || {}).isContentEditable;
        if ((e.key === 'k' && (e.ctrlKey || e.metaKey)) || (e.key === '/' && !typing)) { e.preventDefault(); input.focus(); input.select(); }
    });
})();
