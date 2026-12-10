/**
 * Leads module (lead, lead-followers views) — loaded by LeadAsset after page-ui.js.
 *
 * Lead status, active/inactive, closing follow-ups, deleting attachments and the
 * "Other" mode field. Requests, loading and error handling come from window.PageUI.
 *
 * URLs come from window.leadUrls (LeadAsset::registerFor()).
 */
(function ($) {
    'use strict';

    var urls = window.leadUrls || {};
    var UI = window.PageUI;

    // ── Lead pipeline status (Dropped asks for a reason) ────────────────

    $(document).on('change', '.js-lead-status', function () {
        var $el = $(this), status = String($el.val());
        var label = $.trim($el.find('option:selected').text());
        var data = {id: $el.data('id'), status: status, reason: ''};

        if (status === String($el.data('prev'))) { return; }

        if (status === '6') {
            Swal.fire({
                title: 'Drop this lead?',
                input: 'textarea',
                inputLabel: 'Reason',
                inputPlaceholder: 'Why is this lead being dropped?',
                inputAttributes: {maxlength: 1000},
                showCancelButton: true,
                confirmButtonText: 'Drop Lead',
                customClass: {confirmButton: 'is-danger'},
                inputValidator: function (v) {
                    v = $.trim(v || '');
                    if (!v) { return 'Please enter a reason.'; }
                    if (v.length < 3) { return 'Please enter a meaningful reason.'; }
                    return null;
                }
            }).then(function (r) {
                if (!r.isConfirmed) { UI.revert($el); return; }
                data.reason = $.trim(r.value);
                UI.send(urls.status, data, $el);
            });
            return;
        }
        Swal.fire({title: 'Change status to "' + label + '"?', icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, change'})
            .then(function (r) { r.isConfirmed ? UI.send(urls.status, data, $el) : UI.revert($el); });
    });

    // ── Active / Inactive ───────────────────────────────────────────────

    $(document).on('change', '.js-lead-active', function () {
        var $el = $(this);
        if (String($el.val()) === String($el.data('prev'))) { return; }
        var label = $.trim($el.find('option:selected').text());
        Swal.fire({title: 'Mark this lead as ' + label + '?', icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, change'})
            .then(function (r) {
                r.isConfirmed ? UI.send(urls.active, {id: $el.data('id'), status: $el.val()}, $el) : UI.revert($el);
            });
    });

    // ── Close a follow-up — the only open one can only be replaced ──────

    $(document).on('click', '.js-close-followup', function (e) {
        e.preventDefault();
        var $btn = $(this), id = $btn.data('id'), onlyOpen = String($btn.data('only-open')) === '1';
        var createUrl = urls.create + (urls.create.indexOf('?') === -1 ? '?' : '&')
            + 'id=' + encodeURIComponent($btn.data('lead')) + '&followup=' + encodeURIComponent(id);
        Swal.fire({
            title: 'Close this follow-up?',
            text: onlyOpen
                ? 'This is the only open follow-up. Create the next follow-up and close this one?'
                : 'Close it now, or create the next follow-up and close this one.',
            icon: 'question',
            showCancelButton: true,
            showDenyButton: !onlyOpen,
            confirmButtonText: 'Create & Close',
            denyButtonText: 'Close Follow-up'
        }).then(function (r) {
            if (r.isConfirmed) { window.location.href = createUrl; }
            else if (r.isDenied) { UI.send(urls.followup, {followupid: id}); }
        });
    });

    // ── Quick follow-up popup (lead lists, #fu-quick-modal) ─────────────

    $(document).on('click', '.js-fu-date', function () {
        var $btn = $(this);
        $btn.addClass('active').siblings('.js-fu-date').removeClass('active');
        $('#fu-quick-date').val($btn.data('date')).trigger('change');
    });
    $(document).on('input change', '#fu-quick-date', function () {
        var v = $(this).val();
        $('.js-fu-date').each(function () { $(this).toggleClass('active', String($(this).data('date')) === v); });
    });

    $(document).on('submit', '#fu-quick-form', function (e) {
        e.preventDefault();
        var $form = $(this), $btn = $form.find('[type=submit]'), $err = $('#fu-quick-error');
        if ($form.data('busy')) { return; }

        $form.find('.is-invalid').removeClass('is-invalid');
        $form.find('.invalid-feedback').remove();
        $err.addClass('d-none').empty();

        $form.data('busy', true);
        $btn.data('label', $btn.html()).prop('disabled', true)
            .html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Saving…');

        $.ajax({url: $form.attr('action'), type: 'POST', data: $form.serialize(), dataType: 'json', timeout: 20000})
            .done(function (res) {
                if (res && res.success) {
                    var modal = bootstrap.Modal.getInstance(document.getElementById('fu-quick-modal'));
                    if (modal) { modal.hide(); }
                    Swal.fire({icon: 'success', title: res.message || 'Follow-up saved', timer: 1300, showConfirmButton: false})
                        .then(function () { location.reload(); });
                    return;
                }
                var errors = (res && res.errors) || {}, unplaced = [];
                $.each(errors, function (field, msg) {
                    var $f = $form.find('[data-field="' + field + '"]');
                    if ($f.length && $f.is(':visible')) {
                        $f.addClass('is-invalid').after($('<div class="invalid-feedback"></div>').text(msg));
                    } else {
                        unplaced.push(msg);
                    }
                });
                if (res && res.message) { unplaced.unshift(res.message); }
                if (unplaced.length) { $err.text(unplaced.join(' ')).removeClass('d-none'); }
                if (!unplaced.length && $.isEmptyObject(errors)) {
                    $err.text('The follow-up could not be saved.').removeClass('d-none');
                }
            })
            .fail(function (xhr, textStatus) {
                var msg = UI.failureMessage(xhr, textStatus);
                $err.text(msg === null ? 'Your session has expired. Taking you to the login page…' : msg).removeClass('d-none');
            })
            .always(function () {
                $form.data('busy', false);
                $btn.prop('disabled', false).html($btn.data('label'));
            });
    });

    // ── Boards (lead/board, lead/projects): drag cards between stage columns ──
    //
    // #lead-board carries data-mode (lead | project), data-move-url and
    // data-transitions ({stage: [stages a card there may move to]}).

    var STAGE_CONVERTED = 'converted', STAGE_DROPPED = 'dropped';

    function inr(v) {
        var n = String(Math.round(v || 0)), last = n.slice(-3), rest = n.slice(0, -3);
        return '₹ ' + (rest ? rest.replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + last : last);
    }

    function board() { return $('#lead-board'); }
    function transitions() { return board().data('transitions') || {}; }
    function colOf(stage) { return board().find('.lb-col[data-stage="' + stage + '"]'); }
    function colLabel(stage) { return $.trim(colOf(stage).find('.js-col-label').text()); }
    function targetsOf($card) { return (transitions()[String($card.attr('data-stage'))] || []).map(String); }

    function bumpColumn(stage, dCount, dValue) {
        var $head = colOf(stage).find('.lb-col-head');
        var count = Math.max(0, (parseInt($head.attr('data-count'), 10) || 0) + dCount);
        var value = Math.max(0, (parseFloat($head.attr('data-value')) || 0) + dValue);
        $head.attr({'data-count': count, 'data-value': value});
        $head.find('.js-col-count').text(count);
        $head.find('.js-col-value').text(inr(value));
    }

    function refreshEmpty(stage) {
        var $col = colOf(stage);
        $col.find('.lb-empty').toggleClass('d-none', $col.find('.lb-card').length > 0);
    }

    /** (Re)build a card's "Move to" menu and drag state from its current stage. */
    function buildMoveMenu($card) {
        var stage = String($card.attr('data-stage')), next = targetsOf($card), $menu = $card.find('.dropdown-menu');
        $menu.find('.js-move-item').remove();
        if (next.length) { $card.attr('draggable', 'true'); } else { $card.removeAttr('draggable'); }
        if (!next.length) { return; }
        $menu.append('<li class="js-move-item"><hr class="dropdown-divider"></li><li class="js-move-item"><h6 class="dropdown-header">Move to</h6></li>');
        next.forEach(function (to) {
            var label = (stage === STAGE_DROPPED ? 'Re-open as ' : '') + colLabel(to);
            $menu.append($('<li class="js-move-item"></li>').append(
                $('<a href="#" class="dropdown-item js-lb-move"></a>').attr('data-to', to).text(label)));
        });
    }

    function confirmMove($card, to) {
        var name = $card.attr('data-name') || 'this lead';
        if (board().data('mode') === 'lead' && to === STAGE_DROPPED) {
            return Swal.fire({
                title: 'Drop "' + name + '"?', input: 'textarea', inputLabel: 'Reason',
                inputPlaceholder: 'Why is this lead being dropped?', inputAttributes: {maxlength: 1000},
                showCancelButton: true, confirmButtonText: 'Drop Lead', customClass: {confirmButton: 'is-danger'},
                inputValidator: function (v) {
                    v = $.trim(v || '');
                    if (!v) { return 'Please enter a reason.'; }
                    if (v.length < 3) { return 'Please enter a meaningful reason.'; }
                    return null;
                }
            });
        }
        if (board().data('mode') === 'lead' && to === STAGE_CONVERTED) {
            return Swal.fire({title: 'Convert "' + name + '" to a project?', text: 'It moves to the Projects board at Project Confirmation.',
                icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, convert'});
        }
        return Promise.resolve({isConfirmed: true});
    }

    function moveCard($card, to) {
        var from = String($card.attr('data-stage'));
        to = String(to);
        if (from === to) { return; }
        if (targetsOf($card).indexOf(to) === -1) {
            Swal.fire({icon: 'info', title: 'Not allowed', text: from === STAGE_CONVERTED
                ? 'Converted leads continue on the Projects board.'
                : 'Dropped leads can only be re-opened by an admin.'});
            return;
        }
        confirmMove($card, to).then(function (r) {
            if (!r || !r.isConfirmed) { return; }
            $card.addClass('is-saving');
            UI.post(board().data('move-url'), {id: $card.attr('data-id'), stage: to, reason: typeof r.value === 'string' ? $.trim(r.value) : ''})
                .done(function (res) {
                    if (!res || !res.success) {
                        Swal.fire({icon: 'warning', title: 'Not moved', text: (res && res.message) || 'The change could not be saved.'});
                        return;
                    }
                    var value = parseFloat($card.attr('data-value')) || 0;
                    colOf(to).find('.lb-col-body').prepend($card);
                    $card.attr('data-stage', to);
                    bumpColumn(from, -1, -value);
                    bumpColumn(to, 1, value);
                    refreshEmpty(from);
                    refreshEmpty(to);
                    if (to === STAGE_CONVERTED || to === STAGE_DROPPED) {
                        // Closed: no follow-ups or edits from the card any more.
                        $card.removeClass('fu-overdue fu-today fu-tomorrow');
                        $card.find('.lb-fu-btn, .fu-chip, .js-open-only').remove();
                    }
                    buildMoveMenu($card);
                    Swal.fire({toast: true, position: 'top-end', icon: 'success', title: res.message || ('Moved to ' + colLabel(to)), timer: 1800, showConfirmButton: false});
                })
                .fail(function (xhr, textStatus) { UI.showFailure(xhr, textStatus); })
                .always(function () { $card.removeClass('is-saving'); });
        });
    }

    $(function () { board().find('.lb-card').each(function () { buildMoveMenu($(this)); }); });

    var $dragCard = null;

    $(document).on('dragstart', '#lead-board .lb-card[draggable="true"]', function (e) {
        $dragCard = $(this);
        var allowed = targetsOf($dragCard), from = String($dragCard.attr('data-stage'));
        e.originalEvent.dataTransfer.effectAllowed = 'move';
        e.originalEvent.dataTransfer.setData('text/plain', $dragCard.attr('data-id'));
        $dragCard.addClass('is-dragging');
        board().find('.lb-col').each(function () {
            var st = String($(this).data('stage'));
            if (st !== from) { $(this).addClass(allowed.indexOf(st) === -1 ? 'is-drop-no' : 'is-drop-ok'); }
        });
    });

    $(document).on('dragend', '#lead-board .lb-card', function () {
        $(this).removeClass('is-dragging');
        board().find('.lb-col').removeClass('is-drop-ok is-drop-no is-over');
        $dragCard = null;
    });

    $(document).on('dragover', '#lead-board .lb-col', function (e) {
        if (!$dragCard || !$(this).hasClass('is-drop-ok')) { return; }
        e.preventDefault();
        e.originalEvent.dataTransfer.dropEffect = 'move';
        $(this).addClass('is-over');
    });

    $(document).on('dragleave', '#lead-board .lb-col', function (e) {
        if (!$.contains(this, e.relatedTarget)) { $(this).removeClass('is-over'); }
    });

    $(document).on('drop', '#lead-board .lb-col', function (e) {
        e.preventDefault();
        var $card = $dragCard, to = $(this).data('stage');
        board().find('.lb-col').removeClass('is-drop-ok is-drop-no is-over');
        if ($card) { moveCard($card, to); }
    });

    // "Move to" menu: same move without dragging (touch screens, keyboard).
    $(document).on('click', '#lead-board .js-lb-move', function (e) {
        e.preventDefault();
        moveCard($(this).closest('.lb-card'), $(this).data('to'));
    });

    // ── List view: stage dropdown (same rules as the board) ─────────────

    $(document).on('change', '.js-lead-stage', function () {
        var $el = $(this), stage = String($el.val()), label = $.trim($el.find('option:selected').text());
        if (stage === String($el.data('prev'))) { return; }
        var name = $el.data('name') || 'this lead';
        if (stage === STAGE_DROPPED) {
            Swal.fire({
                title: 'Drop "' + name + '"?', input: 'textarea', inputLabel: 'Reason',
                inputPlaceholder: 'Why is this lead being dropped?', inputAttributes: {maxlength: 1000},
                showCancelButton: true, confirmButtonText: 'Drop Lead', customClass: {confirmButton: 'is-danger'},
                inputValidator: function (v) {
                    v = $.trim(v || '');
                    if (!v) { return 'Please enter a reason.'; }
                    if (v.length < 3) { return 'Please enter a meaningful reason.'; }
                    return null;
                }
            }).then(function (r) {
                if (!r.isConfirmed) { UI.revert($el); return; }
                UI.send(urls.stage, {id: $el.data('id'), stage: stage, reason: $.trim(r.value)}, $el);
            });
            return;
        }
        Swal.fire({title: 'Move "' + name + '" to ' + label + '?', icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, move'})
            .then(function (r) { r.isConfirmed ? UI.send(urls.stage, {id: $el.data('id'), stage: stage, reason: ''}, $el) : UI.revert($el); });
    });

    // ── Remove a lead attachment (edit form) ────────────────────────────

    $(document).on('click', '.js-delete-attachment', function (e) {
        e.preventDefault();
        var id = $(this).data('id'), name = $(this).data('name') || 'this attachment';
        Swal.fire({
            title: 'Delete attachment?',
            text: name + ' will be removed from the lead.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            customClass: {confirmButton: 'is-danger'}
        }).then(function (r) { if (r.isConfirmed) { UI.send(urls.deleteAt, {id: id}); } });
    });

    // ── "Other" mode reveals its text field ─────────────────────────────

    $(document).on('change', '[data-other-mode]', function () {
        var $wrap = $($(this).data('other-mode')), isOther = String($(this).val()) === '5';
        $wrap.toggle(isOther);
        if (!isOther) {
            var $input = $wrap.find('input');
            $input.val('');
            var $form = $input.closest('form');
            if ($form.data('yiiActiveForm')) { $form.yiiActiveForm('validateAttribute', $input.attr('id')); }
        }
    });

    // ── Smart form helpers ───────────────────────────────────────────────

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
    function money(v) { return '₹' + Math.round(v).toLocaleString('en-IN'); }

    // Live duplicate check: same phone / email on another lead or a client.
    var dupTimer = null, dupLast = '';
    function checkDuplicates() {
        var $box = $('#lead-dup-alert');
        if (!$box.length || !urls.dup) { return; }
        var params = {
            phone: $('#lead-contact_no').val() || '', phone2: $('#lead-contact_no2').val() || '',
            mobile: $('#lead-contact_person_mobile').val() || '', email: $('#lead-email').val() || '',
            id: $box.data('id') || ''
        };
        var key = JSON.stringify(params);
        if (key === dupLast) { return; }
        dupLast = key;
        if ((params.phone + params.phone2 + params.mobile).replace(/\D/g, '').length < 6 && params.email.indexOf('@') < 0) {
            $box.addClass('d-none').empty();
            return;
        }
        $.getJSON(urls.dup, params).done(function (r) {
            var m = (r && r.matches) || [];
            if (!m.length) { $box.addClass('d-none').empty(); return; }
            var items = m.map(function (d) {
                var name = d.url ? '<a href="' + esc(d.url) + '" target="_blank" rel="noopener">' + esc(d.name) + '</a>' : esc(d.name);
                return '<li>' + name + ' <span class="text-muted">— same ' + esc(d.match) + ' · ' + esc(d.detail) + '</span></li>';
            });
            $box.html('<i class="fas fa-user-friends me-1"></i><strong>This contact may already exist.</strong> Check before adding a second lead:<ul>' + items.join('') + '</ul>')
                .removeClass('d-none');
        });
    }
    $(document).on('input change', '#lead-contact_no, #lead-contact_no2, #lead-contact_person_mobile, #lead-email', function () {
        clearTimeout(dupTimer);
        dupTimer = setTimeout(checkDuplicates, 450);
    });
    $(function () { if ($('#lead-dup-alert').length) { checkDuplicates(); } });

    // Value estimate from products of interest × site area (catalogue prices).
    $(document).on('click', '.js-lead-estimate', function () {
        var $out = $('#lead-estimate');
        var ids = $('#lead-interestids').val() || [];
        var area = parseFloat($('#lead-site_area').val());
        if (!ids.length || !(area > 0)) {
            $out.html('<i class="fas fa-info-circle me-1"></i>Pick the products of interest and enter the approx. area first.').removeClass('d-none');
            return;
        }
        $out.html('<i class="fas fa-spinner fa-spin me-1"></i>Calculating…').removeClass('d-none');
        $.getJSON(urls.estimate, {interest: ids, area: area, unit: $('#lead-area_unit').val()}).done(function (r) {
            var e = r && r.estimate;
            if (!e || !e.lines.length) { $out.text('No estimate available.'); return; }
            var rows = e.lines.map(function (l) {
                if (!l.products) { return '<div class="text-muted">' + esc(l.category) + ': ' + esc(l.note) + '</div>'; }
                var range = l.low === l.high ? money(l.typical) : money(l.low) + ' – ' + money(l.high);
                return '<div><strong>' + esc(l.category) + '</strong>: ' + range +
                    ' <button type="button" class="btn btn-link js-use-estimate" data-value="' + l.typical + '">use ' + money(l.typical) + '</button></div>';
            });
            $out.html(rows.join('') + '<div class="text-muted mt-1">' + esc(e.area) + ' ' + esc(e.unit) + ' at catalogue prices, before GST.</div>');
        }).fail(function () {
            $out.text('Could not calculate the estimate. Please try again.');
        });
    });
    $(document).on('click', '.js-use-estimate', function () {
        $('#lead-lead_value').val($(this).data('value')).trigger('change');
    });

})(jQuery);
