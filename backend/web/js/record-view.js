/**
 * Lead / project workspace (view pages) — loaded by RecordViewAsset after page-ui.js.
 *
 * Reads its settings from the page wrapper:
 *   <div class="rv-page" data-id="…" data-urls='{"addNote":…}' data-notes='[…]' data-users='{…}'>
 *
 * - Notes: quick-note buttons, add (Ctrl+Enter), edit own notes
 * - Click-to-edit client fields  (.rv-edit[data-field])
 * - Team cards: people / site visit date (.rv-edit[data-assign])
 * - Attachments: click or drop to upload, remove
 * - Stage buttons: lead stage (data-stage) or project status (data-status)
 */
(function ($) {
    'use strict';

    var UI = window.PageUI;
    var $page = $('.rv-page').first();
    if (!$page.length) { return; }

    var id    = $page.data('id');
    var urls  = $page.data('urls') || {};
    var users = $page.data('users') || {};

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }

    function toast(msg, icon) {
        Swal.fire({toast: true, position: 'top-end', icon: icon || 'success', title: msg, timer: 1800, showConfirmButton: false});
    }

    /** POST, then call ok(res) on success; shows the server's message otherwise. */
    function send(url, data, ok, always) {
        data = $.extend({id: id}, data || {});
        return UI.post(url, data)
            .done(function (res) {
                if (res && res.success) { ok(res); return; }
                Swal.fire({icon: 'warning', title: 'Not saved', text: (res && res.message) || 'Please try again.'});
            })
            .fail(function (xhr, ts) { UI.showFailure(xhr, ts); })
            .always(function () { if (always) { always(); } });
    }

    // ── Notes ───────────────────────────────────────────────────────────

    var $notes = $page.find('.rv-notes');

    function initials(name) {
        var p = $.trim(name || '?').split(/\s+/);
        return ((p[0] || '?').charAt(0) + (p.length > 1 ? p[p.length - 1].charAt(0) : '')).toUpperCase();
    }

    function noteHtml(n) {
        return '<li class="rv-note" data-note-id="' + n.id + '">' +
            '<div class="rv-note-ico" aria-hidden="true">' + esc(initials(n.author)) + '</div>' +
            '<div class="rv-note-body">' +
                '<div class="rv-note-head"><strong>' + esc(n.author) + '</strong>' +
                    '<time title="' + esc(n.at) + '">' + esc(n.when) + (n.edited ? ' · edited' : '') + '</time>' +
                    (n.canEdit ? '<button type="button" class="btn btn-link js-note-edit" aria-label="Edit note"><i class="fas fa-pen"></i></button>' : '') +
                '</div>' +
                '<div class="rv-note-text">' + esc(n.note) + '</div>' +
            '</div></li>';
    }

    function renderNotes(list) {
        $notes.html(list.map(noteHtml).join(''));
        $page.find('.rv-notes-empty').toggleClass('d-none', list.length > 0);
        $page.find('.js-notes-count').text(list.length ? '(' + list.length + ')' : '');
    }

    var noteList = $page.data('notes') || [];
    if ($notes.length) { renderNotes(noteList); }

    function addNote(text, $btn) {
        text = $.trim(text || '');
        if (!text) {
            $page.find('.js-note-input').trigger('focus');
            return;
        }
        $btn = $btn || $page.find('.js-note-add');
        $btn.prop('disabled', true).addClass('is-busy');
        send(urls.addNote, {note: text}, function (res) {
            noteList.unshift(res.note);
            renderNotes(noteList);
            $page.find('.js-note-input').val('');
            toast(res.message || 'Note added.');
        }, function () { $btn.prop('disabled', false).removeClass('is-busy'); });
    }

    $page.on('click', '.js-note-add', function () {
        addNote($page.find('.js-note-input').val(), $(this));
    });
    $page.on('keydown', '.js-note-input', function (e) {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
            e.preventDefault();
            addNote($(this).val());
        }
    });
    // Quick notes save in one click, so confirm first (easy to tap the wrong one).
    $page.on('click', '.js-quick-note', function () {
        var $btn = $(this), text = $btn.data('note');
        Swal.fire({
            title: 'Add this note?', text: text, icon: 'question',
            showCancelButton: true, confirmButtonText: 'Add note', cancelButtonText: 'Cancel', focusConfirm: true
        }).then(function (r) {
            if (r.isConfirmed) { addNote(text, $btn); }
        });
    });

    $page.on('click', '.js-note-edit', function () {
        var $li = $(this).closest('.rv-note'), noteId = $li.data('note-id');
        var n = noteList.filter(function (x) { return x.id === noteId; })[0];
        if (!n || $li.find('textarea').length) { return; }
        var $text = $li.find('.rv-note-text');
        $text.html('<textarea class="form-control form-control-sm" rows="2" maxlength="2000"></textarea>' +
            '<div class="mt-1 d-flex gap-1"><button type="button" class="btn btn-primary btn-sm js-note-save">Save</button>' +
            '<button type="button" class="btn btn-outline-secondary btn-sm js-note-cancel">Cancel</button></div>');
        $text.find('textarea').val(n.note).trigger('focus');
    });
    $page.on('click', '.js-note-cancel', function () { renderNotes(noteList); });
    $page.on('click', '.js-note-save', function () {
        var $li = $(this).closest('.rv-note'), noteId = $li.data('note-id'), $b = $(this);
        $b.prop('disabled', true);
        send(urls.updateNote, {note_id: noteId, note: $li.find('textarea').val()}, function (res) {
            noteList = noteList.map(function (x) { return x.id === noteId ? res.note : x; });
            renderNotes(noteList);
            toast(res.message || 'Note updated.');
        }, function () { $b.prop('disabled', false); });
    });

    // ── Click-to-edit fields and team cards ─────────────────────────────

    function closeEditor($v) {
        $v.siblings('.rv-editor').remove();
        $v.removeClass('d-none');
    }

    function setDisplay($v, text) {
        var empty = !text || text === '—';
        $v.find('.rv-text').text(empty ? '—' : text);
        $v.toggleClass('is-empty', empty);
    }

    $page.on('click', '.rv-edit', function () {
        var $v = $(this);
        if ($v.siblings('.rv-editor').length) { return; }
        var kind = $v.data('kind') || 'text', value = $v.attr('data-value') || '', $input;

        if (kind === 'user') {
            $input = $('<select class="form-select form-select-sm"></select>');
            if (!$v.data('required')) { $input.append('<option value="">— Not assigned —</option>'); }
            $.each(users, function (uid, name) { $input.append($('<option>').val(uid).text(name)); });
            $input.val(value);
        } else if (kind === 'datetime') {
            $input = $('<input type="datetime-local" class="form-control form-control-sm">').val(value);
        } else if (kind === 'textarea') {
            $input = $('<textarea class="form-control form-control-sm" rows="2"></textarea>').val(value);
        } else {
            $input = $('<input class="form-control form-control-sm">').attr('type', kind === 'email' ? 'email' : (kind === 'tel' ? 'tel' : 'text')).val(value);
        }
        $input.attr('aria-label', $v.data('label') || 'Value');

        var $ed = $('<div class="rv-editor"></div>').append($input,
            '<button type="button" class="btn btn-primary btn-sm js-ed-save">Save</button>',
            (kind === 'datetime' && !$v.data('required') ? '<button type="button" class="btn btn-outline-danger btn-sm js-ed-clear">Clear</button>' : ''),
            '<button type="button" class="btn btn-outline-secondary btn-sm js-ed-cancel">Cancel</button>');
        $v.addClass('d-none').after($ed);
        $input.trigger('focus');
    });

    function saveEditor($ed, clear) {
        var $v = $ed.siblings('.rv-edit'), $input = $ed.find('input, select, textarea').first();
        var value = clear ? '' : $.trim($input.val() || '');
        var isAssign = !!$v.data('assign');
        var data = isAssign ? {field: $v.data('assign'), value: value} : {field: $v.data('field'), value: value};
        $ed.find('button').prop('disabled', true);
        send(isAssign ? urls.assign : urls.field, data, function (res) {
            $v.attr('data-value', isAssign ? value : (res.value || ''));
            setDisplay($v, isAssign ? res.label : res.value);
            closeEditor($v);
            if ($v.data('assign') === 'site_visit_date') { $v.closest('li').removeClass('is-overdue'); }
            toast(res.message || 'Saved.');
        }, function () { $ed.find('button').prop('disabled', false); });
    }

    $page.on('click', '.js-ed-save', function () { saveEditor($(this).closest('.rv-editor'), false); });
    $page.on('click', '.js-ed-clear', function () { saveEditor($(this).closest('.rv-editor'), true); });
    $page.on('click', '.js-ed-cancel', function () { closeEditor($(this).closest('.rv-editor').siblings('.rv-edit')); });
    $page.on('keydown', '.rv-editor input, .rv-editor select', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); saveEditor($(this).closest('.rv-editor'), false); }
        if (e.key === 'Escape') { closeEditor($(this).closest('.rv-editor').siblings('.rv-edit')); }
    });

    // ── Attachments ─────────────────────────────────────────────────────

    var $drop = $page.find('.rv-drop'), $files = $page.find('.rv-files');
    var $picker = $page.find('.js-file-input');

    function fileHtml(f) {
        var icon = f.ext === 'pdf' ? 'fa-file-pdf' : (/^(xls|xlsx|csv)$/.test(f.ext) ? 'fa-file-excel' : (/^(doc|docx)$/.test(f.ext) ? 'fa-file-word' : 'fa-file'));
        return '<div class="rv-file-wrap position-relative" data-file-id="' + f.id + '">' +
            '<a class="rv-file" href="' + esc(f.url) + '" target="_blank" rel="noopener" title="' + esc(f.name) + '">' +
                (f.image ? '<img src="' + esc(f.url) + '" alt="" loading="lazy">' : '<i class="fas ' + icon + ' rv-file-ico' + (f.ext === 'pdf' ? '' : ' is-doc') + '"></i>') +
                '<span>' + esc(f.name) + '</span></a>' +
            (urls.deleteFile ? '<button type="button" class="rv-file-del js-file-del" aria-label="Remove ' + esc(f.name) + '"><i class="fas fa-times"></i></button>' : '') +
            '</div>';
    }

    function refreshFilesEmpty() {
        var n = $files.children().length;
        $page.find('.rv-files-empty').toggleClass('d-none', n > 0);
        $page.find('.js-files-count').text(n ? '(' + n + ')' : '');
    }

    function upload(fileList) {
        if (!fileList || !fileList.length || !urls.upload) { return; }
        var fd = new FormData();
        fd.append('id', id);
        fd.append(yii.getCsrfParam(), yii.getCsrfToken());
        $.each(fileList, function (_, f) { fd.append('attachments[]', f); });
        $drop.addClass('is-busy').find('.js-drop-label').text('Uploading…');
        $.ajax({url: urls.upload, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json', timeout: 120000})
            .done(function (res) {
                if (!res || !res.success) {
                    Swal.fire({icon: 'warning', title: 'Not uploaded', text: (res && res.message) || 'Please try again.'});
                    return;
                }
                $files.prepend(res.files.map(fileHtml).join(''));
                refreshFilesEmpty();
                toast(res.message || 'Uploaded.');
            })
            .fail(function (xhr, ts) { UI.showFailure(xhr, ts); })
            .always(function () {
                $drop.removeClass('is-busy').find('.js-drop-label').text($drop.data('label'));
                $picker.val('');
            });
    }

    $drop.data('label', $drop.find('.js-drop-label').text());
    $drop.on('click', function () { $picker.trigger('click'); });
    $drop.on('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $picker.trigger('click'); } });
    $picker.on('change', function () { upload(this.files); });
    $drop.on('dragover dragenter', function (e) { e.preventDefault(); $drop.addClass('is-over'); });
    $drop.on('dragleave dragend drop', function () { $drop.removeClass('is-over'); });
    $drop.on('drop', function (e) {
        e.preventDefault();
        upload(e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files);
    });

    $page.on('click', '.js-file-del', function (e) {
        e.preventDefault();
        var $w = $(this).closest('[data-file-id]'), fid = $w.data('file-id');
        Swal.fire({title: 'Remove this file?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Remove', customClass: {confirmButton: 'is-danger'}})
            .then(function (r) {
                if (!r.isConfirmed) { return; }
                var data = {};
                data[urls.deleteParam || 'id'] = fid;
                UI.post(urls.deleteFile, data)
                    .done(function (res) {
                        if (!res || !res.success) { Swal.fire({icon: 'warning', title: 'Not removed', text: (res && res.message) || ''}); return; }
                        $w.remove();
                        refreshFilesEmpty();
                        toast(res.message || 'Removed.');
                    })
                    .fail(function (xhr, ts) { UI.showFailure(xhr, ts); });
            });
    });

    // ── Stage / status buttons ──────────────────────────────────────────

    function setActive($btn) {
        $btn.closest('.rv-stages').find('.rv-stage').removeClass('is-active').attr('aria-pressed', 'false');
        $btn.addClass('is-active').attr('aria-pressed', 'true');
    }

    // Lead stage (New / Cold / Warm / Hot / Converted / Dropped). Reloads: the stage changes what the page offers.
    $page.on('click', '.rv-stage[data-stage]', function () {
        var $b = $(this), stage = String($b.data('stage')), label = $.trim($b.text());
        if ($b.hasClass('is-active') || $b.prop('disabled')) { return; }
        var go = function (reason) {
            $b.prop('disabled', true);
            send(urls.stage, {stage: stage, reason: reason || ''}, function (res) {
                setActive($b);
                toast(res.message || 'Stage changed.');
                setTimeout(function () { window.location.reload(); }, 700);
            }, function () { $b.prop('disabled', false); });
        };
        if (stage === 'dropped') {
            Swal.fire({
                title: 'Drop this lead?', input: 'textarea', inputLabel: 'Reason',
                inputPlaceholder: 'Why is this lead being dropped?', inputAttributes: {maxlength: 1000},
                showCancelButton: true, confirmButtonText: 'Drop lead', customClass: {confirmButton: 'is-danger'},
                inputValidator: function (v) {
                    v = $.trim(v || '');
                    if (!v) { return 'Please enter a reason.'; }
                    if (v.length < 3) { return 'Please enter a meaningful reason.'; }
                    return null;
                }
            }).then(function (r) { if (r.isConfirmed) { go($.trim(r.value)); } });
            return;
        }
        var text = stage === 'converted' ? 'The lead is closed as won and moves to Projects. Converted leads cannot be edited.' : '';
        Swal.fire({title: 'Move this lead to ' + label + '?', text: text, icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, move'})
            .then(function (r) { if (r.isConfirmed) { go(''); } });
    });

    // Project status (In progress / Waiting / Completed / Hold).
    $page.on('click', '.rv-stage[data-status]', function () {
        var $b = $(this), status = String($b.data('status')), label = $.trim($b.text());
        if ($b.hasClass('is-active') || $b.prop('disabled')) { return; }
        Swal.fire({title: 'Change status to "' + label + '"?', icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, change'})
            .then(function (r) {
                if (!r.isConfirmed) { return; }
                $b.prop('disabled', true);
                send(urls.status, {status: status}, function (res) {
                    setActive($b);
                    if (res.completed && typeof window.projectAskLiveDate === 'function') {
                        window.projectAskLiveDate({projectId: id, canStartAmc: !!$page.data('can-start-amc'), reload: true});
                    } else {
                        toast(res.message || 'Status changed.');
                        setTimeout(function () { window.location.reload(); }, 700);
                    }
                }, function () { $b.prop('disabled', false); });
            });
    });

    // ── Side tabs: remember the open tab in the URL hash ────────────────

    var $tabs = $page.find('.rv-tabs [data-bs-toggle="pill"]');
    if ($tabs.length) {
        var hash = window.location.hash;
        if (hash && $tabs.filter('[href="' + hash + '"]').length && window.bootstrap) {
            bootstrap.Tab.getOrCreateInstance($tabs.filter('[href="' + hash + '"]')[0]).show();
        }
        $tabs.on('shown.bs.tab', function () {
            if (history.replaceState) { history.replaceState(null, '', $(this).attr('href')); }
        });
    }
})(jQuery);
