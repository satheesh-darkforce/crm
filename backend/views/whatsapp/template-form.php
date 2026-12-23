<?php
/**
 * New WhatsApp template — sent to WhatsApp (Meta) for review on save.
 * Left: the form in three steps. Right: a live phone preview.
 *
 * @var \yii\web\View $this
 * @var array $form     name, language, category, header, body, examples[], footer, buttons[]
 * @var array $errors
 * @var bool  $configured
 */

use backend\components\WhatsApp;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'New WhatsApp template';
$this->params['breadcrumbs'] = [['label' => 'WhatsApp', 'url' => ['index']], ['label' => 'Templates', 'url' => ['templates']], 'New template'];
$buttons = array_pad($form['buttons'], 3, '');
$business = Yii::$app->params['app.name'] ?? 'Your business';
$catIcons = ['UTILITY' => 'fa-bell', 'MARKETING' => 'fa-bullhorn'];
$counter = fn(string $id, int $max) => '<span class="tf-count" data-for="' . $id . '" data-max="' . $max . '">0 / ' . $max . '</span>';

$this->registerCss(<<<CSS
.wa-tf .tf-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
.wa-tf .tf-step { padding: 20px 22px; border-bottom: 1px solid #eef0f3; }
.wa-tf .tf-step:last-child { border-bottom: 0; }
.wa-tf .tf-step-head { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; }
.wa-tf .tf-step-no { width: 26px; height: 26px; border-radius: 50%; background: #d9fdd3; color: #0a5c36; font-weight: 700; font-size: .8rem;
    display: inline-flex; align-items: center; justify-content: center; }
.wa-tf .tf-step-title { font-weight: 600; color: #111827; }
.wa-tf .tf-step-sub { font-size: .8rem; color: #6b7280; }
.wa-tf .form-label { font-weight: 500; font-size: .875rem; margin-bottom: 4px; display: flex; justify-content: space-between; align-items: baseline; }
.wa-tf .tf-opt { color: #9ca3af; font-weight: 400; }
.wa-tf .tf-count { font-size: .75rem; color: #9ca3af; font-weight: 400; }
.wa-tf .tf-count.is-over { color: #dc3545; font-weight: 600; }
.wa-tf .tf-help { font-size: .78rem; color: #6b7280; margin-top: 4px; }
.wa-tf .tf-cats { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.wa-tf .tf-cat { position: relative; display: flex; gap: 10px; padding: 12px; border: 1.5px solid #e5e7eb; border-radius: 12px; cursor: pointer; margin: 0; }
.wa-tf .tf-cat input { position: absolute; opacity: 0; }
.wa-tf .tf-cat .tf-cat-icon { flex: 0 0 34px; height: 34px; border-radius: 9px; background: #f3f4f6; color: #6b7280; display: flex; align-items: center; justify-content: center; }
.wa-tf .tf-cat .tf-cat-name { font-weight: 600; font-size: .9rem; }
.wa-tf .tf-cat .tf-cat-desc { font-size: .76rem; color: #6b7280; line-height: 1.35; }
.wa-tf .tf-cat:has(input:checked) { border-color: #25d366; background: #f3fdf6; }
.wa-tf .tf-cat:has(input:checked) .tf-cat-icon { background: #25d366; color: #fff; }
.wa-tf .tf-cat:has(input:focus-visible) { box-shadow: 0 0 0 3px rgba(37,211,102,.25); }
.wa-tf .tf-editor { border: 1px solid #dee2e6; border-radius: 10px; overflow: hidden; }
.wa-tf .tf-editor:focus-within { border-color: #25d366; box-shadow: 0 0 0 3px rgba(37,211,102,.15); }
.wa-tf .tf-toolbar { display: flex; align-items: center; gap: 2px; padding: 4px 6px; background: #f9fafb; border-bottom: 1px solid #eef0f3; }
.wa-tf .tf-toolbar button { border: 0; background: none; border-radius: 6px; padding: 3px 8px; font-size: .82rem; color: #374151; }
.wa-tf .tf-toolbar button:hover { background: #e5e7eb; }
.wa-tf .tf-toolbar .tf-ph-btn { color: #0a5c36; font-weight: 500; }
.wa-tf .tf-editor textarea { border: 0; border-radius: 0; box-shadow: none !important; resize: vertical; min-height: 140px; }
.wa-tf .tf-samples { background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 12px; margin-top: 10px; }
.wa-tf .tf-samples .input-group-text { font-family: monospace; font-size: .8rem; background: #fff3cd; border-color: #fde68a; }
.wa-tf .form-control:focus, .wa-tf .form-select:focus { border-color: #25d366; box-shadow: 0 0 0 3px rgba(37,211,102,.15); }
.wa-tf .tf-btn-input { position: relative; }
.wa-tf .tf-btn-input .fa-reply { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: .75rem; }
.wa-tf .tf-btn-input input { padding-left: 30px; }

/* Phone preview */
.wa-tf .tf-side { position: sticky; top: 84px; }
.wa-tf .tf-phone { width: 100%; max-width: 360px; margin: 0 auto; border-radius: 30px; padding: 10px; background: #111827; box-shadow: 0 20px 40px -18px rgba(0,0,0,.45); }
.wa-tf .tf-screen { border-radius: 22px; overflow: hidden; background: #efeae2; display: flex; flex-direction: column; height: 520px; }
.wa-tf .tf-bar { background: #075e54; color: #fff; display: flex; align-items: center; gap: 10px; padding: 12px 14px; }
.wa-tf .tf-bar .tf-av { width: 34px; height: 34px; border-radius: 50%; background: #25d366; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .85rem; }
.wa-tf .tf-bar .tf-biz { font-weight: 600; font-size: .92rem; line-height: 1.1; }
.wa-tf .tf-bar .tf-biz-sub { font-size: .7rem; opacity: .8; }
.wa-tf .tf-chat { flex: 1; overflow-y: auto; padding: 14px 12px; background-color: #efeae2;
    background-image: radial-gradient(rgba(0,0,0,.035) 1px, transparent 1px); background-size: 14px 14px; }
.wa-tf .tf-day { text-align: center; margin-bottom: 10px; }
.wa-tf .tf-day span { background: #fff; color: #54656f; font-size: .7rem; padding: 3px 10px; border-radius: 7px; box-shadow: 0 1px .5px rgba(0,0,0,.13); }
.wa-tf .tf-bubble { position: relative; background: #fff; border-radius: 0 8px 8px 8px; padding: 7px 9px 6px; max-width: 92%; font-size: .87rem; color: #111b21;
    box-shadow: 0 1px .5px rgba(0,0,0,.13); word-wrap: break-word; }
.wa-tf .tf-bubble::before { content: ''; position: absolute; left: -7px; top: 0; border-width: 0 8px 8px 0; border-style: solid; border-color: transparent #fff transparent transparent; }
.wa-tf .tf-bubble .tf-h { font-weight: 700; margin-bottom: 3px; }
.wa-tf .tf-bubble .tf-b { white-space: pre-wrap; }
.wa-tf .tf-bubble .tf-b.is-empty { color: #9ca3af; font-style: italic; }
.wa-tf .tf-bubble .tf-f { color: #667781; font-size: .76rem; margin-top: 4px; }
.wa-tf .tf-bubble .tf-t { text-align: right; color: #667781; font-size: .66rem; margin-top: 2px; }
.wa-tf .tf-qr { max-width: 92%; display: flex; flex-direction: column; gap: 3px; margin-top: 3px; }
.wa-tf .tf-qr span { background: #fff; border-radius: 8px; text-align: center; padding: 7px; color: #027eb5; font-size: .85rem; font-weight: 500; box-shadow: 0 1px .5px rgba(0,0,0,.13); }
.wa-tf .tf-qr span i { font-size: .72rem; margin-right: 5px; }
.wa-tf .wa-ph { background: #fff3cd; border-radius: 4px; padding: 0 3px; font-family: monospace; font-size: .85em; }
.wa-tf .tf-tips { font-size: .8rem; color: #4b5563; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px 14px; margin-top: 14px; }
.wa-tf .tf-tips li { margin-bottom: 3px; }
@media (max-width: 991.98px) { .wa-tf .tf-side { position: static; } .wa-tf .tf-cats { grid-template-columns: 1fr; } }
CSS);
?>
<div class="ui-page wa-tf">
    <div class="ui-head">
        <div>
            <h1>New WhatsApp template</h1>
            <div class="ui-sub"><i class="fab fa-whatsapp text-success me-1"></i>WhatsApp reviews every template before it can be sent — usually within minutes.</div>
        </div>
        <div><?= Html::a('<i class="fas fa-arrow-left me-1"></i>Templates', ['templates'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?></div>
    </div>

    <?php if (!$configured): ?>
        <div class="alert alert-warning py-2"><i class="fas fa-plug me-1"></i>WhatsApp is not connected, so templates cannot be submitted yet.</div>
    <?php endif; ?>
    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <div class="fw-semibold mb-1"><i class="fas fa-circle-exclamation me-1"></i>Please fix <?= count($errors) === 1 ? 'this' : 'these' ?> before submitting</div>
            <ul class="mb-0 ps-3"><?php foreach ($errors as $e): ?><li><?= Html::encode($e) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= Url::to(['template-create']) ?>" id="tpl-form" autocomplete="off">
        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
        <div class="row g-4">
            <div class="col-xl-7 col-lg-7">
                <div class="tf-card">
                    <!-- 1. Basics -->
                    <div class="tf-step">
                        <div class="tf-step-head"><span class="tf-step-no">1</span>
                            <div><div class="tf-step-title">Basics</div><div class="tf-step-sub">How the template is named and what kind of message it is.</div></div></div>
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="tpl-name"><span>Template name <span class="text-danger">*</span></span><?= $counter('tpl-name', 512) ?></label>
                                <input class="form-control" id="tpl-name" name="Template[name]" value="<?= Html::encode($form['name']) ?>" maxlength="512" required placeholder="site_visit_reminder">
                                <div class="tf-help">Small letters, numbers and _ only. Only your team sees it.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="tpl-lang">Language</label>
                                <?= Html::dropDownList('Template[language]', $form['language'], WhatsApp::TEMPLATE_LANGUAGES, ['class' => 'form-select', 'id' => 'tpl-lang']) ?>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Category</label>
                                <div class="tf-cats">
                                    <?php foreach (WhatsApp::TEMPLATE_CATEGORIES as $key => $label): [$title, $desc] = array_map('trim', explode('—', $label, 2)) + [1 => '']; ?>
                                        <label class="tf-cat">
                                            <input type="radio" name="Template[category]" value="<?= $key ?>" <?= $form['category'] === $key ? 'checked' : '' ?>>
                                            <span class="tf-cat-icon"><i class="fas <?= $catIcons[$key] ?? 'fa-tag' ?>"></i></span>
                                            <span><span class="tf-cat-name d-block"><?= Html::encode($title) ?></span><span class="tf-cat-desc d-block"><?= Html::encode(ucfirst($desc)) ?></span></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Content -->
                    <div class="tf-step">
                        <div class="tf-step-head"><span class="tf-step-no">2</span>
                            <div><div class="tf-step-title">Message</div><div class="tf-step-sub">What the client reads. Use placeholders for details that change per client.</div></div></div>
                        <div class="mb-3">
                            <label class="form-label" for="tpl-header"><span>Header <span class="tf-opt">optional</span></span><?= $counter('tpl-header', 60) ?></label>
                            <input class="form-control" id="tpl-header" name="Template[header]" value="<?= Html::encode($form['header']) ?>" maxlength="60" placeholder="Your site visit is booked">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="tpl-body"><span>Message <span class="text-danger">*</span></span><?= $counter('tpl-body', 1024) ?></label>
                            <div class="tf-editor">
                                <div class="tf-toolbar" role="toolbar" aria-label="Formatting">
                                    <button type="button" data-wrap="*" title="Bold"><i class="fas fa-bold"></i></button>
                                    <button type="button" data-wrap="_" title="Italic"><i class="fas fa-italic"></i></button>
                                    <button type="button" data-wrap="~" title="Strikethrough"><i class="fas fa-strikethrough"></i></button>
                                    <span class="mx-1 text-muted">|</span>
                                    <button type="button" class="tf-ph-btn" id="tpl-add-ph" title="Insert the next placeholder"><i class="fas fa-plus me-1"></i>Placeholder</button>
                                </div>
                                <textarea class="form-control" id="tpl-body" name="Template[body]" rows="6" maxlength="1024" required
                                          placeholder="Hi {{1}}, your free site visit with <?= Html::encode($business) ?> is booked for {{2}}. Reply here if you need to change it."><?= Html::encode($form['body']) ?></textarea>
                            </div>
                            <div class="tf-help">Placeholders look like <code>{{1}}</code>, <code>{{2}}</code> — you fill them in each time you send. They cannot be the very first or last thing.</div>

                            <div class="tf-samples" id="tpl-examples-wrap">
                                <div class="small fw-semibold mb-1"><i class="fas fa-lightbulb text-warning me-1"></i>Sample values <span class="text-danger">*</span></div>
                                <div class="tf-help mt-0 mb-2">WhatsApp's reviewers see these examples — use realistic values.</div>
                                <div class="row g-2" id="tpl-examples">
                                    <?php foreach ($form['examples'] as $i => $ex): ?>
                                        <div class="col-md-6"><div class="input-group input-group-sm"><span class="input-group-text">{{<?= $i + 1 ?>}}</span>
                                            <input class="form-control" name="Template[examples][]" value="<?= Html::encode($ex) ?>" placeholder="e.g. Ravi"></div></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label class="form-label" for="tpl-footer"><span>Footer <span class="tf-opt">optional</span></span><?= $counter('tpl-footer', 60) ?></label>
                            <input class="form-control" id="tpl-footer" name="Template[footer]" value="<?= Html::encode($form['footer']) ?>" maxlength="60" placeholder="<?= Html::encode($business) ?>">
                        </div>
                    </div>

                    <!-- 3. Buttons -->
                    <div class="tf-step">
                        <div class="tf-step-head"><span class="tf-step-no">3</span>
                            <div><div class="tf-step-title">Quick replies <span class="tf-opt fw-normal">optional</span></div><div class="tf-step-sub">Up to 3 buttons the client can tap to answer.</div></div></div>
                        <div class="row g-2">
                            <?php foreach ($buttons as $i => $b): ?>
                                <div class="col-md-4"><div class="tf-btn-input"><i class="fas fa-reply"></i>
                                    <input class="form-control form-control-sm tpl-btn" name="Template[buttons][]" value="<?= Html::encode($b) ?>" maxlength="25"
                                           placeholder="<?= ['Yes, confirm', 'Change date', 'Call me'][$i] ?>" aria-label="Button <?= $i + 1 ?>"></div></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-5 col-lg-5">
                <div class="tf-side">
                    <div class="tf-phone" aria-label="Preview">
                        <div class="tf-screen">
                            <div class="tf-bar">
                                <i class="fas fa-arrow-left small"></i>
                                <span class="tf-av"><?= Html::encode(mb_strtoupper(mb_substr($business, 0, 1))) ?></span>
                                <span><span class="tf-biz d-block"><?= Html::encode($business) ?> <i class="fas fa-circle-check small" style="color:#25d366"></i></span><span class="tf-biz-sub d-block">Business account</span></span>
                            </div>
                            <div class="tf-chat">
                                <div class="tf-day"><span>TODAY</span></div>
                                <div class="tf-bubble">
                                    <div class="tf-h" id="pv-header"></div>
                                    <div class="tf-b" id="pv-body"></div>
                                    <div class="tf-f" id="pv-footer"></div>
                                    <div class="tf-t"><?= date('h:i a') ?></div>
                                </div>
                                <div class="tf-qr" id="pv-buttons"></div>
                            </div>
                        </div>
                    </div>
                    <div class="d-grid gap-2 mt-3" style="max-width:360px;margin:0 auto">
                        <button class="btn btn-success" <?= $configured ? '' : 'disabled' ?>><i class="fas fa-paper-plane me-1"></i>Submit for review</button>
                        <?= Html::a('Cancel', ['templates'], ['class' => 'btn btn-link btn-sm text-muted']) ?>
                    </div>
                    <div class="tf-tips" style="max-width:360px;margin-left:auto;margin-right:auto">
                        <div class="fw-semibold mb-1"><i class="fas fa-circle-check text-success me-1"></i>Tips for quick approval</div>
                        <ul class="mb-0 ps-3">
                            <li>Say who you are and why you are writing.</li>
                            <li>Keep placeholders inside a sentence, not alone.</li>
                            <li>Offers and greetings go under <b>Marketing</b>.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
<?php
$this->registerJs(<<<'JS'
(function () {
    function esc(s) { return $('<div>').text(s).html(); }
    // WhatsApp formatting: *bold* _italic_ ~strike~
    function fmt(html) {
        return html.replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/(^|\W)_([^_\n]+)_(?=\W|$)/g, '$1<i>$2</i>').replace(/~([^~\n]+)~/g, '<s>$1</s>');
    }
    function placeholders() {
        var m = ($('#tpl-body').val() || '').match(/\{\{(\d+)\}\}/g) || [];
        return m.reduce(function (n, p) { return Math.max(n, parseInt(p.replace(/\D/g, ''), 10)); }, 0);
    }
    function syncExamples() {
        var n = placeholders(), $box = $('#tpl-examples'), have = $box.children().length;
        for (var i = have; i < n; i++) {
            $box.append('<div class="col-md-6"><div class="input-group input-group-sm"><span class="input-group-text">{{' + (i + 1) + '}}</span>' +
                '<input class="form-control" name="Template[examples][]" placeholder="' + (i === 0 ? 'e.g. Ravi' : 'e.g. 24 Dec, 11 am') + '"></div></div>');
        }
        $box.children().each(function (i) { $(this).toggle(i < n).find('input').prop('disabled', i >= n); });
        $('#tpl-examples-wrap').toggle(n > 0);
    }
    function counters() {
        $('.tf-count').each(function () {
            var len = ($('#' + this.dataset.for).val() || '').length, max = +this.dataset.max;
            $(this).text(len + ' / ' + max).toggleClass('is-over', len > max * 0.9);
        });
    }
    function preview() {
        var ex = $('#tpl-examples input').map(function () { return $(this).val(); }).get();
        var raw = $('#tpl-body').val() || '';
        var body = fmt(esc(raw)).replace(/\{\{(\d+)\}\}/g, function (all, d) {
            var v = ex[parseInt(d, 10) - 1];
            return '<span class="wa-ph">' + (v ? esc(v) : all) + '</span>';
        });
        $('#pv-header').text($('#tpl-header').val()).toggle(!!$.trim($('#tpl-header').val()));
        $('#pv-body').html(raw ? body : 'Your message appears here…').toggleClass('is-empty', !raw);
        $('#pv-footer').text($('#tpl-footer').val()).toggle(!!$.trim($('#tpl-footer').val()));
        $('#pv-buttons').html($('.tpl-btn').map(function () {
            var v = $.trim($(this).val()); return v ? '<span><i class="fas fa-reply"></i>' + esc(v) + '</span>' : null;
        }).get().join(''));
        counters();
    }
    function insert(before, after) {
        var t = document.getElementById('tpl-body'), s = t.selectionStart, e = t.selectionEnd;
        var sel = t.value.slice(s, e);
        t.value = t.value.slice(0, s) + before + sel + (after || '') + t.value.slice(e);
        t.focus();
        t.selectionStart = s + before.length;
        t.selectionEnd = s + before.length + sel.length;
        $(t).trigger('input');
    }
    $('#tpl-name').on('input', function () {
        var v = this.value.toLowerCase().replace(/[\s-]+/g, '_').replace(/[^a-z0-9_]/g, '');
        if (v !== this.value) { this.value = v; }
    });
    $('.tf-toolbar [data-wrap]').on('click', function () { insert(this.dataset.wrap, this.dataset.wrap); });
    $('#tpl-add-ph').on('click', function () { insert('{{' + (placeholders() + 1) + '}}'); });
    $('#tpl-form').on('input change', 'input, textarea, select', function () { syncExamples(); preview(); });
    syncExamples(); preview();
})();
JS);
?>
