<?php
/**
 * WhatsApp inbox — conversation list on the left, the open chat on the right
 * (#wa-pane; js/whatsapp.js loads views/whatsapp/_chat.php into it). On small
 * screens the chat slides in instead (_drawer.php). The list refreshes itself.
 *
 * @var \yii\web\View $this
 * @var \yii\data\ActiveDataProvider $provider
 * @var array  $rows          WhatsAppInbox::hydrate() rows
 * @var string $q
 * @var bool   $unread        only conversations with unread messages
 * @var int    $allCount      conversations (for the tab)
 * @var int    $unreadCount   conversations with unread messages (for the tab)
 * @var bool   $configured    WhatsApp Business connected in Company Settings
 * @var bool   $canChat
 * @var bool   $canAnyNumber  may chat with numbers that are not their leads ("New chat")
 */

use common\components\UserAccess;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'WhatsApp';
// No title strip: the page's own header row carries the title, so the chat gets the height.
$this->params['hideTitlebar'] = true;
$listVars = compact('provider', 'rows', 'q', 'unread', 'canChat', 'canAnyNumber');

$this->registerCss(<<<CSS
.wa-inbox { --wa-green: #25d366; --wa-dark: #075e54; --wa-line: #eef0f3; }
.wa-inbox .wa-top { margin: 16px 0 12px; align-items: center; }
.wa-inbox .wa-top h1 { margin: 0; font-size: 1.35rem; }
.wa-inbox .wa-top-icon { width: 34px; height: 34px; border-radius: 10px; background: #25d366; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 1.2rem; }
.wa-inbox .wa-shell { display: grid; grid-template-columns: minmax(320px, 400px) 1fr; height: calc(100vh - 185px); min-height: 480px;
    background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; overflow: hidden; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
.wa-inbox .wa-side { display: flex; flex-direction: column; min-height: 0; min-width: 0; border-right: 1px solid #e5e7eb; }
.wa-inbox .wa-tools { padding: 12px; border-bottom: 1px solid var(--wa-line); }
.wa-inbox .wa-search { position: relative; }
.wa-inbox .wa-search .fa-magnifying-glass { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: .85rem; }
.wa-inbox .wa-search input { padding-left: 34px; border-radius: 10px; background: #f3f4f6; border-color: transparent; }
.wa-inbox .wa-search input:focus { background: #fff; border-color: var(--wa-green); box-shadow: 0 0 0 3px rgba(37,211,102,.15); }
.wa-inbox .wa-search .wa-clear { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); color: #9ca3af; }
.wa-inbox .wa-tabs { display: flex; gap: 6px; margin-top: 10px; }
.wa-inbox .wa-tabs a { padding: 4px 12px; border-radius: 999px; font-size: .82rem; font-weight: 500; color: #4b5563; background: #f3f4f6; text-decoration: none; }
.wa-inbox .wa-tabs a.active { background: #d9fdd3; color: #0a5c36; }
.wa-inbox .wa-tabs a .n { margin-left: 4px; opacity: .7; }
.wa-inbox .wa-list { flex: 1; overflow-y: auto; }
.wa-inbox .wa-row { display: flex; gap: 12px; width: 100%; padding: 10px 14px; background: none; border: 0; border-bottom: 1px solid var(--wa-line);
    text-align: left; color: inherit; text-decoration: none; position: relative; }
.wa-inbox .wa-row:hover { background: #f5f6f6; }
.wa-inbox .wa-row.is-active { background: #f0f2f5; }
.wa-inbox .wa-row.is-active::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: var(--wa-green); }
.wa-inbox .wa-avatar { flex: 0 0 46px; height: 46px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
    font-weight: 600; font-size: 1.05rem; color: #fff; background: var(--av, #cfd4da); }
.wa-inbox .wa-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1px; }
.wa-inbox .wa-line { display: flex; align-items: center; gap: 8px; min-width: 0; }
.wa-inbox .wa-name { flex: 1; min-width: 0; font-weight: 600; color: #111b21; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-inbox .wa-time { flex: 0 0 auto; font-size: .75rem; color: #667781; }
.wa-inbox .wa-snippet { flex: 1; min-width: 0; font-size: .875rem; color: #667781; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-inbox .wa-tick-s { font-size: .72rem; margin-right: 4px; color: #8696a0; }
.wa-inbox .wa-tick-s.is-read { color: #53bdeb; }
.wa-inbox .wa-tick-s.is-failed { color: #ea4335; }
.wa-inbox .wa-meta { font-size: .72rem; color: #8696a0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-inbox .wa-meta.is-new { color: #b45309; }
.wa-inbox .wa-row.has-unread .wa-time { color: var(--wa-green); font-weight: 600; }
.wa-inbox .wa-row.has-unread .wa-snippet { color: #111b21; font-weight: 500; }
.wa-inbox .wa-count { flex: 0 0 auto; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px; background: var(--wa-green); color: #fff;
    font-size: .72rem; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; }
.wa-inbox .wa-list-empty { text-align: center; color: #667781; padding: 48px 24px; }
.wa-inbox .wa-list-empty .fab { font-size: 2.4rem; color: #c7ccd1; margin-bottom: 10px; display: block; }
.wa-inbox .wa-list-pager { padding: 10px; display: flex; justify-content: center; }
.wa-inbox .wa-list-pager .pagination { margin: 0; }
.wa-inbox #wa-pane { min-width: 0; min-height: 0; display: flex; flex-direction: column; background: #efeae2; }
.wa-inbox #wa-pane .wa-chat { height: 100%; }
.wa-inbox #wa-pane .wa-head .btn-close { display: none; }
.wa-inbox .wa-welcome { margin: auto; text-align: center; color: #667781; max-width: 360px; padding: 24px; }
.wa-inbox .wa-welcome .wa-welcome-icon { width: 84px; height: 84px; border-radius: 50%; background: #d9fdd3; color: var(--wa-dark);
    display: flex; align-items: center; justify-content: center; font-size: 2.6rem; margin: 0 auto 16px; }
.wa-inbox .wa-welcome h2 { font-size: 1.2rem; color: #111b21; font-weight: 600; }
.wa-new-modal .modal-dialog { max-width: 340px; }
.wa-new-modal .modal-content { border: 0; border-radius: 16px; box-shadow: 0 24px 48px -12px rgba(16,24,40,.25); overflow: hidden; }
.wa-new-modal .wa-new-head { display: flex; align-items: center; gap: 10px; padding: 14px 16px 10px; }
.wa-new-modal .wa-new-icon { width: 36px; height: 36px; border-radius: 10px; background: #25d366; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 1.2rem; }
.wa-new-modal .wa-new-title { font-weight: 600; font-size: 1rem; color: #111b21; line-height: 1.2; }
.wa-new-modal .wa-new-sub { font-size: .78rem; color: #667781; }
.wa-new-modal .btn-close { font-size: .7rem; align-self: flex-start; }
.wa-new-modal .wa-new-body { padding: 4px 16px 16px; }
.wa-new-modal .input-group-text { background: #f3f4f6; color: #374151; font-weight: 500; border-radius: 10px 0 0 10px; }
.wa-new-modal .form-control { border-radius: 0 10px 10px 0; font-size: 1rem; letter-spacing: .02em; }
/* site.css forces the purple focus ring with !important on every input. */
.wa-new-modal #wa-new-number:focus { border-color: #25d366 !important; box-shadow: 0 0 0 3px rgba(37,211,102,.15) !important; }
.wa-new-modal #wa-new-number.is-bad { border-color: #dc3545 !important; box-shadow: 0 0 0 3px rgba(220,53,69,.12) !important; }
.wa-new-modal .wa-new-error { font-size: .76rem; color: #dc3545; margin-top: 6px; }
.wa-new-modal .wa-new-hint { font-size: .74rem; color: #8696a0; margin-top: 6px; }
.btn-wa { background: #25d366; border-color: #25d366; color: #fff; font-weight: 600; border-radius: 10px; padding: 8px 12px; }
.btn-wa:hover, .btn-wa:focus { background: #1ebe5b; border-color: #1ebe5b; color: #fff; }
@media (max-width: 991.98px) {
    .wa-inbox .wa-shell { grid-template-columns: minmax(0, 1fr); height: auto; min-height: 0; }
    .wa-inbox .wa-side { border-right: 0; }
    .wa-inbox .wa-list { max-height: none; }
    .wa-inbox #wa-pane { display: none; }
}
CSS);
?>
<div class="ui-page wa-inbox">
    <div class="ui-head wa-top">
        <div class="d-flex align-items-center gap-2">
            <span class="wa-top-icon"><i class="fab fa-whatsapp"></i></span>
            <h1>WhatsApp</h1>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (UserAccess::checkAccess('whatsapp/templates')): ?>
                <?= Html::a('<i class="fas fa-file-lines me-1"></i>Templates', ['templates'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
            <?php endif; ?>
            <?php if (UserAccess::checkAccess('settings/company')): ?>
                <?= Html::a('<i class="fas fa-gear"></i>', ['/settings/company', 'tab' => 'whatsapp'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false, 'title' => 'WhatsApp settings', 'aria-label' => 'WhatsApp settings']) ?>
            <?php endif; ?>
            <?php if ($canChat && $canAnyNumber): ?>
                <button type="button" class="btn btn-success btn-sm" id="wa-new-chat"><i class="fas fa-pen-to-square me-1"></i>New chat</button>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$configured): ?>
        <div class="alert alert-warning d-flex gap-2 align-items-center py-2">
            <i class="fas fa-plug"></i>
            <div>WhatsApp Business is not connected — messages cannot be sent or received.
                <?= UserAccess::checkAccess('settings/company')
                    ? Html::a('Connect it', ['/settings/company', 'tab' => 'whatsapp']) . '.'
                    : 'Ask an admin to connect it.' ?></div>
        </div>
    <?php endif; ?>

    <div class="wa-shell">
        <aside class="wa-side">
            <div class="wa-tools">
                <form method="get" action="<?= Url::to(['index']) ?>" class="wa-search" role="search">
                    <i class="fas fa-magnifying-glass"></i>
                    <input type="search" name="q" value="<?= Html::encode($q) ?>" class="form-control form-control-sm" placeholder="Search name, number or message" aria-label="Search chats">
                    <?php if ($unread): ?><input type="hidden" name="show" value="unread"><?php endif; ?>
                </form>
                <nav class="wa-tabs" aria-label="Filter chats">
                    <?= Html::a('All<span class="n">' . $allCount . '</span>', ['index', 'q' => $q ?: null], ['class' => $unread ? '' : 'active', 'encode' => false]) ?>
                    <?= Html::a('Unread<span class="n">' . $unreadCount . '</span>', ['index', 'q' => $q ?: null, 'show' => 'unread'], ['class' => $unread ? 'active' : '', 'encode' => false]) ?>
                </nav>
            </div>
            <div class="wa-list" id="wa-list"><?= $this->render('_inbox_list', $listVars) ?></div>
        </aside>

        <section id="wa-pane" aria-label="Chat">
            <div class="wa-welcome">
                <div class="wa-welcome-icon"><i class="fab fa-whatsapp"></i></div>
                <h2>Pick a conversation</h2>
                <div class="small">Choose a chat on the left to read and reply<?= $canChat && $canAnyNumber ? ', or start a new one with any number.' : '.' ?></div>
                <?php if ($canChat && $canAnyNumber): ?>
                    <button type="button" class="btn btn-success btn-sm mt-3 js-new-chat"><i class="fas fa-pen-to-square me-1"></i>New chat</button>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<?php if ($canChat): ?><?= $this->render('_drawer') ?><?php endif; ?>
<?php if ($canChat && $canAnyNumber): $cc = preg_replace('/\D+/', '', (string)\backend\components\Settings::get('wa.countryCode', '91')) ?: '91'; ?>
<div class="modal fade wa-new-modal" id="wa-new-modal" tabindex="-1" aria-labelledby="wa-new-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="wa-new-form" novalidate>
            <div class="wa-new-head">
                <span class="wa-new-icon"><i class="fab fa-whatsapp"></i></span>
                <div class="flex-grow-1">
                    <div class="wa-new-title" id="wa-new-title">New chat</div>
                    <div class="wa-new-sub">Message any mobile number</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="wa-new-body">
                <label class="visually-hidden" for="wa-new-number">Mobile number</label>
                <div class="input-group">
                    <span class="input-group-text">+<?= Html::encode($cc) ?></span>
                    <input type="tel" class="form-control" id="wa-new-number" inputmode="tel" autocomplete="off" placeholder="98765 43210" maxlength="20">
                </div>
                <div class="wa-new-hint" id="wa-new-hint">Other countries: type the full number with its code, e.g. +971 50 123 4567</div>
                <div class="wa-new-error d-none" id="wa-new-error" role="alert"><i class="fas fa-circle-exclamation me-1"></i>Enter a 10-digit mobile number, or the full number with its country code.</div>
                <button class="btn btn-wa w-100 mt-3"><i class="fab fa-whatsapp me-1"></i>Open chat</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php
$chatUrl = Url::to(['/whatsapp/chat']);
$listUrl = Url::current(['partial' => 1]);
$this->registerJs(<<<JS
(function () {
    var current = null;   // phone of the open chat

    function markActive() {
        $('#wa-list .wa-row').removeClass('is-active');
        if (!current) { return; }
        $('#wa-list .wa-row').filter(function () { return String($(this).data('phone') || '').slice(-10) === current.slice(-10); })
            .addClass('is-active').removeClass('has-unread').find('.wa-count').remove();
    }
    $(document).on('wa:open', function (e, url) {
        var m = /[?&]phone=([^&]+)/.exec(url || '');
        current = m ? decodeURIComponent(m[1]).replace(/\\D+/g, '') : null;
        markActive();
    });

    // Keep the list fresh (new messages, unread counts) without reloading the page.
    function refresh() {
        if (document.hidden) { return; }
        $.get('$listUrl').done(function (html) {
            var \$list = $('#wa-list'), top = \$list.scrollTop();
            \$list.html(html).scrollTop(top);
            markActive();
        });
    }
    setInterval(refresh, 15000);
    $(document).on('hidden.bs.offcanvas', '#wa-drawer', refresh);

    // New chat: small dialog (#wa-new-modal) → open the chat on that number.
    var modalEl = document.getElementById('wa-new-modal');
    function showError(on) {
        $('#wa-new-number').toggleClass('is-bad', on);
        $('#wa-new-error').toggleClass('d-none', !on);
        $('#wa-new-hint').toggleClass('d-none', on);
    }
    $(document).on('click', '#wa-new-chat, .js-new-chat', function () {
        if (!modalEl) { return; }
        showError(false);
        $('#wa-new-number').val('');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
    if (modalEl) {
        modalEl.addEventListener('shown.bs.modal', function () { $('#wa-new-number').trigger('focus'); });
        $('#wa-new-number').on('input', function () { showError(false); });
        $('#wa-new-form').on('submit', function (e) {
            e.preventDefault();
            var raw = $('#wa-new-number').val(), d = String(raw || '').replace(/\\D+/g, '').replace(/^0+/, '');
            if (d.length !== 10 && (d.length < 11 || d.length > 15)) { showError(true); $('#wa-new-number').trigger('focus'); return; }
            bootstrap.Modal.getInstance(modalEl).hide();
            WaChat.open('$chatUrl?phone=' + encodeURIComponent(d));
        });
    }
})();
JS);
?>
