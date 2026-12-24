/**
 * WhatsApp chat panel (offcanvas #wa-drawer, views/whatsapp/_drawer.php).
 *
 * Open:  any [.js-wa-open][data-url] (or WaChat.open(url)) → loads views/whatsapp/_chat.php into the panel.
 * While open, new messages and delivery ticks are fetched every POLL_MS.
 * Loaded by LeadAsset after page-ui.js (window.PageUI).
 */
(function ($) {
    'use strict';

    var POLL_MS = 5000, TICKS = {
        sent: 'fa-check', delivered: 'fa-check-double', read: 'fa-check-double is-read', failed: 'fa-triangle-exclamation is-failed'
    };
    var UI = window.PageUI, timer = null, busy = false;

    function $chat() { return $('#wa-chat'); }

    function scrollDown() {
        var t = document.getElementById('wa-thread');
        if (t) { t.scrollTop = t.scrollHeight; }
    }

    function append(html, last) {
        if (!html) { return; }
        $('#wa-empty').remove();
        var $thread = $('#wa-thread'), $new = $(html);
        // Skip bubbles already shown (a send and a poll can return the same message).
        $new = $new.filter(function () { return !this.dataset || !$thread.find('.wa-msg[data-id="' + this.dataset.id + '"]').length; });
        $thread.append($new);
        if (last) { $chat().attr('data-last', Math.max(parseInt($chat().attr('data-last'), 10) || 0, last)); }
        scrollDown();
    }

    function setSession(open) {
        $chat().attr('data-session', open ? 1 : 0);
        $('#wa-window').toggleClass('d-none', !!open);
        $('#wa-text, #wa-send').prop('disabled', !open);
    }

    function poll() {
        var $c = $chat();
        if (!$c.length || busy) { return; }
        $.getJSON($c.data('poll-url'), {after: $c.attr('data-last') || 0}).done(function (r) {
            if (!r) { return; }
            append(r.html, r.last);
            $.each(r.statuses || {}, function (id, status) {
                var $tick = $('#wa-thread .wa-msg[data-id="' + id + '"] .wa-tick');
                if ($tick.length && $tick.attr('data-status') !== status) {
                    $tick.attr({'class': 'fas wa-tick ' + (TICKS[status] || TICKS.sent), 'data-status': status, title: status});
                }
            });
            setSession(r.sessionOpen);
        });
    }

    function stopPolling() { if (timer) { clearInterval(timer); timer = null; } }

    function open(url) {
        // The inbox has a chat pane beside the list (#wa-pane); use it when it is on screen,
        // otherwise (other pages, small screens) slide the panel in from the right.
        var pane = document.getElementById('wa-pane'), el = document.getElementById('wa-drawer'), $body;
        if (pane && pane.offsetParent !== null) {
            $body = $(pane);
            if (el) { $(el).find('.wa-drawer-body').empty(); }
        } else if (el) {
            $body = $(el).find('.wa-drawer-body');
            if (pane) { $(pane).find('#wa-chat').remove(); }
            bootstrap.Offcanvas.getOrCreateInstance(el).show();
        } else {
            return;
        }
        $body.html('<div class="wa-loading"><div class="spinner-border spinner-border-sm me-2" role="status"></div>Opening chat…</div>');
        stopPolling();
        $(document).trigger('wa:open', [url]);
        $.ajax({url: url, dataType: 'html', timeout: 20000})
            .done(function (html) {
                $body.html(html);
                scrollDown();
                if ($('#wa-form').length) { timer = setInterval(poll, POLL_MS); }
                $('#wa-text:enabled').trigger('focus');
            })
            .fail(function (xhr, textStatus) {
                var msg = UI.failureMessage(xhr, textStatus) || 'Your session has expired. Please log in again.';
                $body.html($('<div class="wa-loading text-danger"></div>').text(msg));
            });
    }

    function send(data, $btn) {
        var $c = $chat();
        busy = true;
        $btn.prop('disabled', true).addClass('is-busy');
        // Chats opened by number (inbox, "New chat") send the number instead of the lead.
        if (String($c.attr('data-phone') || '') !== '') { data.phone = $c.attr('data-phone'); } else { data.lead = $c.data('lead'); }
        UI.post($c.data('send-url'), data)
            .done(function (r) {
                if (r && r.html) { append(r.html, r.last); }
                if (r && r.success) {
                    $('#wa-text').val('').trigger('input');
                    $('#wa-tpl-select').val('').trigger('change');
                } else {
                    Swal.fire({icon: 'warning', title: 'Not sent', text: (r && r.message) || 'WhatsApp did not accept the message.'});
                }
            })
            .fail(function (xhr, textStatus) { UI.showFailure(xhr, textStatus); })
            .always(function () {
                busy = false;
                $btn.removeClass('is-busy').prop('disabled', $btn.is('#wa-send') && String($c.attr('data-session')) !== '1');
            });
    }

    // ── Events ───────────────────────────────────────────────────────────

    // For other scripts, e.g. the inbox's "New chat": WaChat.open('/whatsapp/chat?phone=…').
    window.WaChat = {open: open};

    $(document).on('click', '.js-wa-open', function (e) {
        e.preventDefault();
        open($(this).data('url'));
    });

    $(document).on('hidden.bs.offcanvas', '#wa-drawer', stopPolling);

    // Free text: Enter sends, Shift+Enter adds a line.
    $(document).on('keydown', '#wa-text', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); $('#wa-form').trigger('submit'); }
    });
    $(document).on('input', '#wa-text', function () {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 140) + 'px';
    });
    $(document).on('submit', '#wa-form', function (e) {
        e.preventDefault();
        var text = $.trim($('#wa-text').val());
        if (text && !busy) { send({text: text}, $('#wa-send')); }
    });

    // Templates: one input per {{n}}, live preview, send.
    function tplPreview() {
        var $opt = $('#wa-tpl-select option:selected'), body = String($opt.data('body') || '');
        $('#wa-tpl-params input').each(function (i) {
            var v = $.trim($(this).val());
            body = body.split('{{' + (i + 1) + '}}').join(v || '{{' + (i + 1) + '}}');
        });
        $('#wa-tpl-preview').text(body).toggleClass('d-none', !body);
    }
    $(document).on('change', '#wa-tpl-select', function () {
        var $opt = $(this).find('option:selected'), n = parseInt($opt.data('params'), 10) || 0, $box = $('#wa-tpl-params').empty();
        for (var i = 1; i <= n; i++) {
            $box.append($('<input type="text" class="form-control form-control-sm mb-1" maxlength="500">')
                .attr({placeholder: 'Value for {{' + i + '}}', 'aria-label': 'Template value ' + i}));
        }
        $('#wa-tpl-send').toggleClass('d-none', !$(this).val());
        tplPreview();
        // Long templates: keep the Send button in view inside the (scrolling) composer.
        if ($(this).val()) { $('#wa-tpl-send')[0].scrollIntoView({block: 'nearest'}); }
    });
    $(document).on('input', '#wa-tpl-params input', tplPreview);
    $(document).on('click', '#wa-tpl-send', function () {
        var $opt = $('#wa-tpl-select option:selected');
        if (!$opt.val() || busy) { return; }
        var params = $('#wa-tpl-params input').map(function () { return $.trim($(this).val()); }).get();
        if (params.some(function (p) { return !p; })) {
            Swal.fire({icon: 'info', title: 'Fill in every value of the template.'});
            return;
        }
        send({template: $opt.val(), language: $opt.data('language'), params: params}, $(this));
    });

})(jQuery);
