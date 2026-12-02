<?php
/**
 * Invoice View — standalone page that mirrors Yii1 protected/views/invoice/view.php.
 * Rendered via renderPartial (no admin layout) so it opens as a clean printable
 * page with the same letterhead document as the PDF.
 *
 * @var \yii\web\View          $this
 * @var \backend\models\Invoice $model
 */

use yii\bootstrap5\Html;
use yii\helpers\Url;

$isProforma  = ((int)$model->invoice_role === \backend\models\Invoice::ROLE_PROFORMA);
$isDraft     = ((int)$model->status === -1);
$isCancelled = (int)$model->invoice_status === 0;
$isIntl      = ((int)$model->invoice_type === 3);

$baseUrl     = Yii::$app->request->baseUrl;
$imgBasePath = $baseUrl . '/';
$csrfParam   = Yii::$app->request->csrfParam;
$csrfToken   = Yii::$app->request->getCsrfToken();
$openParam   = Yii::$app->request->get('open', '');
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice <?= Html::encode($model->invoice_no ?: '#' . $model->id) ?> — <?= Html::encode(Yii::$app->params['app.name'] ?? 'Green Divine') ?></title>

<!-- Bootstrap 5 + Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@sweetalert2/theme-default@5/default.min.css">

<style>
body { margin: 0; background: #f7f7f7; }
.action-bar {
    max-width: 793px;
    margin: 8px auto;
    padding: 8px 0;
    display: flex;
    justify-content: flex-end;
    gap: 6px;
    flex-wrap: wrap;
}
/* Force browsers to keep background images (the letterhead) when printing.
   Chrome/Edge still respect the user's "Background graphics" toggle, but with this
   hint it defaults to ON for our document. */
html, body, #invoice_div, #printdiv {
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
    color-adjust: exact !important;
}
@media print {
    .action-bar, .convert-bar { display: none !important; }
    @page { size: A4; margin: 0; }
    html, body { margin: 0 !important; padding: 0 !important; background: white !important; }
    #invoice_div { page-break-inside: avoid; }
    #printdiv {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color-adjust: exact !important;
    }
}
</style>
<meta name="csrf-param" content="<?= \yii\helpers\Html::encode($csrfParam) ?>">
<meta name="csrf-token" content="<?= \yii\helpers\Html::encode($csrfToken) ?>">
</head>
<body>
<?php foreach (['success' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $fk => $fc): if ($fm = Yii::$app->session->getFlash($fk)): ?>
<div class="action-bar"><div class="alert alert-<?= $fc ?> py-2 mb-0 w-100"><?= Html::encode($fm) ?></div></div>
<?php endif; endforeach; ?>

<!-- ── Action bar (Print / Download / Back / Confirm) ── -->
<div class="action-bar">
    <?php if ($isDraft): ?>
        <a href="<?= Url::to(['update', 'id' => $model->id]) ?>" class="btn btn-primary btn-sm">Back to Edit</a>
        <form id="confirm-invoice-form" method="post" action="<?= Url::to(['confirminvoice', 'id' => $model->id]) ?>" style="display:inline">
            <input type="hidden" name="<?= $csrfParam ?>" value="<?= $csrfToken ?>">
            <button type="button" class="btn btn-info btn-sm" id="btn-confirm-invoice">Confirm and Save</button>
        </form>
    <?php elseif (!$isCancelled): ?>
        <button type="button" class="btn btn-success btn-sm" onclick="window.print()">
            <i class="bi bi-printer"></i> Print
        </button>
        <a href="<?= Url::to(['download-pdf', 'id' => $model->id]) ?>" class="btn btn-secondary btn-sm" target="_blank">
            <i class="bi bi-file-earmark-pdf"></i> Download PDF
        </a>
    <?php endif; ?>
    <?php if ($model->client_id && \common\components\UserAccess::checkAccess('client/view')): ?>
        <a href="<?= Url::to(['/client/view', 'id' => $model->client_id]) ?>" class="btn btn-outline-secondary btn-sm" title="Client"><i class="bi bi-person"></i> <?= \yii\helpers\Html::encode($model->client->client_name ?? 'Client') ?></a>
    <?php endif; ?>
    <?php if ($model->quotation_id && $model->quotation && \common\components\UserAccess::checkAccess('client-quotation/view')): ?>
        <a href="<?= Url::to(['/client-quotation/view', 'id' => $model->quotation_id]) ?>" class="btn btn-outline-secondary btn-sm" title="Quotation"><i class="bi bi-file-earmark-text"></i> <?= \yii\helpers\Html::encode($model->quotation->quote_no) ?></a>
    <?php endif; ?>
    <?php if (!$isDraft && !$isCancelled && (int) $model->payment_status !== 2 && (int) $model->invoice_role === 1 && \common\components\UserAccess::checkAccess('invoice/create-receipt')): ?>
        <a href="<?= Url::to(['create-receipt', 'invoice_id' => $model->id]) ?>" class="btn btn-success btn-sm"><i class="bi bi-cash-coin"></i> Record payment</a>
    <?php endif; ?>
    <?php if (!$isDraft && \common\components\UserAccess::checkAccess('mail/send')): ?>
        <a href="<?= Url::to(['/mail/send', 'type' => 'invoice', 'id' => $model->id, 'purpose' => 'send']) ?>" class="btn btn-primary btn-sm"><i class="bi bi-envelope"></i> Email invoice</a>
        <?php if (!$isCancelled && (int) $model->payment_status !== 2): ?>
            <a href="<?= Url::to(['/mail/send', 'type' => 'invoice', 'id' => $model->id, 'purpose' => 'reminder']) ?>" class="btn btn-outline-warning btn-sm"><i class="bi bi-bell"></i> Send reminder</a>
        <?php endif; ?>
    <?php endif; ?>
    <?php if (!$isDraft && !$isCancelled && (int) $model->payment_status === 2 && $model->client_id && \common\components\UserAccess::checkAccess('review/request')): ?>
        <button type="button" class="btn btn-outline-success btn-sm" data-rv-request="<?= Url::to(['/review/request']) ?>" data-client="<?= (int) $model->client_id ?>" data-invoice="<?= (int) $model->id ?>"><i class="bi bi-star"></i> Ask for a review</button>
    <?php endif; ?>
    <a href="<?= Url::to([$isProforma ? 'proforma' : 'index']) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Back
    </a>
</div>

<!-- ── Invoice document (shared with print.php / download-pdf) ── -->
<?= $this->render('_invoice_doc', [
    'model'       => $model,
    'imgBasePath' => $imgBasePath,
    'isPdf'       => false,
]) ?>

<?php if (!$isDraft && \common\components\UserAccess::checkAccess('mail/send') && ($mails = \backend\models\EmailLog::forDocument('invoice', (int) $model->id, 10))): ?>
<div class="action-bar mail-history d-block" style="margin-top:16px">
    <div class="card">
        <div class="card-header bg-white fw-semibold small"><i class="bi bi-clock-history me-1"></i> Emails sent for this invoice (<?= count($mails) ?>)</div>
        <ul class="list-group list-group-flush small">
            <?php foreach ($mails as $m): [$mst, $mtone] = $m->getStatusPill(); ?>
            <li class="list-group-item d-flex gap-2 align-items-center">
                <span class="flex-grow-1 text-truncate">
                    <?= \common\components\UserAccess::checkAccess('mail/index') ? Html::a(Html::encode($m->subject), ['/mail/view', 'id' => $m->id], ['class' => 'text-reset fw-medium']) : Html::encode($m->subject) ?>
                    <span class="text-muted d-block"><?= Html::encode($m->getPurposeLabel()) ?> · <?= Html::encode($m->to_email) ?> · <?= date('d M Y, h:i a', strtotime($m->created_at)) ?></span>
                </span>
                <span class="badge text-bg-<?= $mtone ?>"<?= $m->error ? ' title="' . Html::encode($m->error) . '"' : '' ?>><?= Html::encode($m->status === 'saved' ? 'Saved only' : $mst) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>


<!-- Bootstrap 5 + SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
// Confirm-and-Save (drafts) — SweetAlert2 prompt before submit
(function () {
    var btn = document.getElementById('btn-confirm-invoice');
    if (!btn) return;
    btn.addEventListener('click', function (e) {
        e.preventDefault();
        Swal.fire({
            icon: 'question',
            title: 'Confirm and Save',
            text: 'Are you sure to save this invoice? An invoice number will be assigned.',
            showCancelButton: true,
            confirmButtonText: 'Yes, save it',
            cancelButtonText: 'Cancel'
        }).then(function (r) {
            if (r.isConfirmed) document.getElementById('confirm-invoice-form').submit();
        });
    });
}());

</script>
<script src="<?= Yii::$app->request->baseUrl ?>/js/review-admin.js?v=<?= @filemtime(Yii::getAlias('@webroot/js/review-admin.js')) ?: 1 ?>"></script>
</body>
</html>
