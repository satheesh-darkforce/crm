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
        $('#wa-text, #wa-send, #wa-clip').prop('disabled', !open);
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
        clearFile();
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
        if (busy) { return; }
        if (picked) { sendFile(text); return; }
        if (text) { send({text: text}, $('#wa-send')); }
    });

    // ── Files: pick (📎, paste or drop), show above the box, send with the text as caption ──

    var picked = null, pickedUrl = null;
    var LIMITS_MB = {image: 5, other: 16};

    function sizeLabel(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

    function clearFile() {
        picked = null;
        if (pickedUrl) { URL.revokeObjectURL(pickedUrl); pickedUrl = null; }
        $('#wa-file').val('');
        $('#wa-attach').addClass('d-none');
        $('#wa-text').attr('placeholder', 'Type a message');
    }

    function pickFile(file) {
        if (!file || !$('#wa-form').length) { return; }
        if (String($chat().attr('data-session')) !== '1') {
            Swal.fire({icon: 'info', title: 'Send a template first', text: 'WhatsApp only allows files after the client has written in the last 24 hours.'});
            return;
        }
        var isImg = /^image\/(jpeg|png)$/.test(file.type), max = isImg ? LIMITS_MB.image : LIMITS_MB.other;
        if (file.size > max * 1048576) {
            Swal.fire({icon: 'warning', title: 'File too large', text: (isImg ? 'Photos' : 'Files') + ' can be at most ' + max + ' MB on WhatsApp.'});
            return;
        }
        clearFile();
        picked = file;
        var ext = (file.name.split('.').pop() || '').toUpperCase(), $thumb = $('#wa-attach-thumb').empty();
        if (isImg) {
            pickedUrl = URL.createObjectURL(file);
            $thumb.append($('<img alt="">').attr('src', pickedUrl));
        } else {
            var icon = /pdf/i.test(ext) ? 'fa-file-pdf' : /docx?/i.test(ext) ? 'fa-file-word' : /xlsx?|csv/i.test(ext) ? 'fa-file-excel'
                : /pptx?/i.test(ext) ? 'fa-file-powerpoint' : /^video\//.test(file.type) ? 'fa-file-video' : /^audio\//.test(file.type) ? 'fa-file-audio' : 'fa-file-lines';
            $thumb.append('<i class="fas ' + icon + '"></i>');
        }
        $('#wa-attach-name').text(file.name);
        $('#wa-attach-meta').text((ext ? ext + ' · ' : '') + sizeLabel(file.size));
        $('#wa-attach').removeClass('d-none');
        $('#wa-text').attr('placeholder', 'Add a caption (optional)').trigger('focus');
    }

    function sendFile(caption) {
        var $c = $chat(), $btn = $('#wa-send'), fd = new FormData();
        fd.append(yii.getCsrfParam(), yii.getCsrfToken());
        fd.append('file', picked, picked.name);
        fd.append('caption', caption || '');
        if (String($c.attr('data-phone') || '') !== '') { fd.append('phone', $c.attr('data-phone')); } else { fd.append('lead', $c.data('lead')); }
        busy = true;
        $btn.prop('disabled', true).addClass('is-busy');
        $('#wa-attach').addClass('is-sending');
        $.ajax({url: $c.data('file-url'), type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json', timeout: 150000})
            .done(function (r) {
                if (r && r.html) { append(r.html, r.last); }
                if (r && r.success) {
                    clearFile();
                    $('#wa-text').val('').trigger('input');
                } else {
                    Swal.fire({icon: 'warning', title: 'Not sent', text: (r && r.message) || 'WhatsApp did not accept the file.'});
                }
            })
            .fail(function (xhr, textStatus) { UI.showFailure(xhr, textStatus); })
            .always(function () {
                busy = false;
                $('#wa-attach').removeClass('is-sending');
                $btn.removeClass('is-busy').prop('disabled', String($c.attr('data-session')) !== '1');
            });
    }

    $(document).on('click', '#wa-clip', function () { $('#wa-file').trigger('click'); });
    $(document).on('change', '#wa-file', function () { if (this.files && this.files[0]) { pickFile(this.files[0]); } });
    $(document).on('click', '#wa-attach-remove', function () { clearFile(); $('#wa-text').trigger('focus'); });
    // Paste a screenshot into the box.
    $(document).on('paste', '#wa-text', function (e) {
        var items = (e.originalEvent.clipboardData || {}).files;
        if (items && items.length) { e.preventDefault(); pickFile(items[0]); }
    });
    // Drag a file onto the chat.
    $(document).on('dragover', '#wa-chat', function (e) { e.preventDefault(); $(this).addClass('is-drop'); });
    $(document).on('dragleave drop', '#wa-chat', function (e) {
        if (e.type === 'dragleave' && this.contains(e.originalEvent.relatedTarget)) { return; }
        $(this).removeClass('is-drop');
        if (e.type === 'drop') {
            e.preventDefault();
            var f = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files;
            if (f && f.length) { pickFile(f[0]); }
        }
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
