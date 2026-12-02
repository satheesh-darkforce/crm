<?php
/**
 * Compose an email for an invoice / quotation / client, with the document PDF attached.
 *
 * @var \yii\web\View $this
 * @var string $type  invoice | quotation | client
 * @var int    $id
 * @var \yii\db\ActiveRecord $doc
 * @var \backend\models\ClientModel|null $client
 * @var string $purpose
 * @var array  $templates  key => [label, subject, body] (placeholders filled)
 * @var array  $form       to, cc, subject, body, attach
 * @var string[] $errors
 * @var \backend\models\EmailLog[] $history
 * @var array  $backUrl
 * @var bool   $configured
 */

use backend\components\Mailbox;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$docLabel = match ($type) {
    'invoice'   => 'Invoice ' . $doc->invoice_no,
    'quotation' => 'Quotation ' . $doc->quote_no,
    default     => $doc->client_name,
};
$this->title = 'Email — ' . $docLabel;
$this->params['breadcrumbs'] = [
    $type === 'invoice' ? ['label' => 'Invoices', 'url' => ['/invoice/index']] : ($type === 'quotation' ? ['label' => 'Quotations', 'url' => ['/client-quotation/index']] : ['label' => 'Clients', 'url' => ['/client/index']]),
    ['label' => $docLabel, 'url' => $backUrl], 'Email',
];
$pdfName = $type === 'invoice' ? ($doc->invoice_no . ' (PDF)') : ($type === 'quotation' ? ('Quotation ' . $doc->quote_no . ' (PDF)') : '');
$this->registerJs('window.MAIL_TEMPLATES = ' . Json::htmlEncode($templates) . ';', \yii\web\View::POS_HEAD);
?>
<div class="ui-page mail-send">
    <div class="ui-head">
        <div>
            <h1>Email <?= Html::encode($docLabel) ?></h1>
            <div class="ui-sub"><?= $client ? 'To ' . Html::encode($client->client_name) : '' ?></div>
        </div>
        <div class="ui-actions"><?= Html::a('<i class="fas fa-arrow-left me-1"></i>Back', $backUrl, ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?></div>
    </div>

    <?php if (!$configured): ?>
        <div class="alert alert-warning"><i class="fas fa-triangle-exclamation me-1"></i>
            Email is not set up yet — messages will only be saved on the server, not delivered.
            <?= \common\components\UserAccess::checkAccess('settings/company') ? Html::a('Set up email', ['/settings/company', 'tab' => 'email'], ['class' => 'alert-link']) : 'Ask an admin to set it up under Settings.' ?>
        </div>
    <?php endif; ?>
    <?php foreach ($errors as $e): ?><div class="alert alert-danger py-2"><?= Html::encode($e) ?></div><?php endforeach; ?>

    <div class="row g-3">
        <div class="col-xl-8">
            <form method="post" enctype="multipart/form-data" class="ui-form" id="mail-form">
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                <input type="hidden" name="Mail[purpose]" id="mail-purpose" value="<?= Html::encode($purpose) ?>">
                <div class="card mb-3">
                    <div class="card-header d-flex flex-wrap gap-2 align-items-center">
                        <span class="me-auto"><i class="fas fa-envelope me-2 text-primary"></i>Message</span>
                        <?php if (count($templates) > 1): ?>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Template">
                                <?php foreach ($templates as $key => $t): ?>
                                    <button type="button" class="btn <?= $key === $purpose ? 'btn-primary' : 'btn-outline-primary' ?> js-mail-template" data-key="<?= Html::encode($key) ?>"><?= Html::encode($t['label']) ?></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body row g-3">
                        <div class="col-md-7">
                            <label class="form-label" for="mail-to">To <span class="text-danger">*</span></label>
                            <input name="Mail[to]" id="mail-to" class="form-control form-control-sm" value="<?= Html::encode($form['to']) ?>" placeholder="client@example.com" required autocomplete="off">
                            <div class="form-text">Several addresses: separate with commas.<?= $client && !$client->email_id ? ' This client has no email saved yet.' : '' ?></div>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="mail-cc">CC</label>
                            <input name="Mail[cc]" id="mail-cc" class="form-control form-control-sm" value="<?= Html::encode($form['cc']) ?>" placeholder="optional" autocomplete="off">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="mail-subject">Subject <span class="text-danger">*</span></label>
                            <input name="Mail[subject]" id="mail-subject" class="form-control form-control-sm" value="<?= Html::encode($form['subject']) ?>" maxlength="255" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="mail-body">Message <span class="text-danger">*</span></label>
                            <textarea name="Mail[body]" id="mail-body" class="form-control form-control-sm" rows="12" required><?= Html::encode($form['body']) ?></textarea>
                            <div class="form-text">Write it the way you want it — line breaks are kept.</div>
                        </div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header ui-section"><span><i class="fas fa-paperclip me-2 text-primary"></i>Attachments</span></div>
                    <div class="card-body">
                        <?php if ($type !== 'client'): ?>
                            <div class="form-check mb-3">
                                <input type="hidden" name="Mail[attach]" value="0">
                                <input class="form-check-input" type="checkbox" name="Mail[attach]" value="1" id="mail-attach" <?= $form['attach'] ? 'checked' : '' ?>>
                                <label class="form-check-label" for="mail-attach"><i class="fas fa-file-pdf text-danger me-1"></i><?= Html::encode($pdfName) ?> — created fresh when you send</label>
                            </div>
                        <?php endif; ?>
                        <label class="form-label" for="mail-files">Add files <small class="text-muted">(optional — up to <?= Mailbox::MAX_FILES ?>, <?= Mailbox::MAX_FILE_MB ?> MB each: PDF, images, Word, Excel)</small></label>
                        <input type="file" name="files[]" id="mail-files" class="form-control form-control-sm" multiple accept=".<?= implode(',.', Mailbox::ALLOWED_EXT) ?>">
                    </div>
                </div>

                <div class="d-flex gap-2 mb-3">
                    <button class="btn btn-primary btn-sm" id="mail-send-btn"><i class="fas fa-paper-plane me-1"></i>Send email</button>
                    <?= Html::a('Cancel', $backUrl, ['class' => 'btn btn-outline-secondary btn-sm']) ?>
                </div>
            </form>
        </div>
        <div class="col-xl-4">
            <?= $this->render('_history', ['items' => $history, 'title' => 'Emails for this ' . ($type === 'client' ? 'client' : $type)]) ?>
        </div>
    </div>
</div>
<?php
$this->registerJs(<<<'JS'
(function () {
    var subj = document.getElementById('mail-subject'), body = document.getElementById('mail-body'), purpose = document.getElementById('mail-purpose');
    var edited = false;
    [subj, body].forEach(function (el) { el.addEventListener('input', function () { edited = true; }); });
    document.querySelectorAll('.js-mail-template').forEach(function (b) {
        b.addEventListener('click', function () {
            var t = (window.MAIL_TEMPLATES || {})[b.getAttribute('data-key')];
            if (!t) { return; }
            var apply = function () {
                subj.value = t.subject; body.value = t.body; purpose.value = b.getAttribute('data-key'); edited = false;
                document.querySelectorAll('.js-mail-template').forEach(function (x) { x.classList.toggle('btn-primary', x === b); x.classList.toggle('btn-outline-primary', x !== b); });
            };
            if (!edited) { apply(); return; }
            Swal.fire({icon: 'question', title: 'Replace your text?', text: 'The subject and message will be replaced with the "' + t.label + '" template.', showCancelButton: true, confirmButtonText: 'Replace'})
                .then(function (r) { if (r.isConfirmed) { apply(); } });
        });
    });
    document.getElementById('mail-form').addEventListener('submit', function () {
        var btn = document.getElementById('mail-send-btn');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending…';
    });
})();
JS);
