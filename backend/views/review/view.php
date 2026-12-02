<?php
/**
 * One review / complaint with the team follow-up (ReviewHub feedback.php?id=).
 *
 * @var \yii\web\View $this
 * @var \backend\models\ReviewSubmission $model
 */

use backend\components\Reviews;
use common\components\UserAccess;
use kartik\select2\Select2;
use yii\bootstrap5\ActiveForm;
use yii\helpers\Html;

$this->title = 'Feedback #' . $model->id;
$this->params['breadcrumbs'] = [['label' => 'Reviews', 'url' => ['index']], ['label' => 'Feedback', 'url' => ['feedback']], $this->title];
$canUpdate = UserAccess::checkAccess('review/update');
$tel = $model->customer_phone ? preg_replace('/[^0-9+]/', '', $model->customer_phone) : '';
$wa  = preg_replace('/\D/', '', (string) $model->customer_phone);
if (strlen($wa) === 10) { $wa = '91' . $wa; }

$linked = [];
if ($model->client && UserAccess::checkAccess('client/view')) {
    $linked[] = ['icon' => 'user', 'label' => 'Client', 'text' => $model->client->client_name, 'url' => ['/client/view', 'id' => $model->client_id], 'tone' => 'accent'];
}
if ($model->invoice && UserAccess::checkAccess('invoice/index')) {
    $linked[] = ['icon' => 'receipt', 'label' => 'Invoice', 'text' => $model->invoice->invoice_no ?: 'Draft', 'url' => ['/invoice/view', 'id' => $model->invoice_id], 'tone' => 'neutral'];
}
if ($model->page) {
    $linked[] = ['icon' => 'qrcode', 'label' => 'Review page', 'text' => $model->page->name, 'sub' => $model->branch ?: null,
        'url' => UserAccess::checkAccess('review/pages') ? ['page-update', 'id' => $model->review_page_id] : null, 'tone' => 'neutral'];
}
?>
<div class="ui-page review-view">
    <div class="ui-head">
        <div>
            <h1>Feedback #<?= (int) $model->id ?></h1>
            <div class="ui-sub">Received <?= date('d M Y, h:i a', strtotime($model->created_at)) ?></div>
        </div>
        <div class="ui-actions">
            <?php if ($tel): ?>
                <?= Html::a('<i class="fas fa-phone me-1"></i>Call', 'tel:' . $tel, ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
                <?= Html::a('<i class="fab fa-whatsapp me-1"></i>WhatsApp', 'https://wa.me/' . $wa, ['class' => 'btn btn-outline-success btn-sm', 'encode' => false, 'target' => '_blank', 'rel' => 'noopener']) ?>
            <?php endif; ?>
            <?= Html::a('<i class="fas fa-arrow-left me-1"></i>All feedback', ['feedback'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
        </div>
    </div>

    <?= $this->render('@backend/views/_ui/_linked', ['items' => $linked]) ?>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center gap-2">
                    <?= Reviews::starsHtml((int) $model->rating) ?>
                    <span class="ui-pill tone-<?= Reviews::STATUS_TONES[$model->status] ?? 'neutral' ?> ms-auto"><?= Html::encode($model->getStatusLabel()) ?></span>
                </div>
                <table class="table ui-detail mb-0">
                    <tr><th>Customer</th><td><?= Html::encode($model->customer_name ?: 'Not given') ?></td></tr>
                    <tr><th>Phone</th><td><?= $tel ? Html::a(Html::encode($model->customer_phone), 'tel:' . $tel) : 'Not given' ?></td></tr>
                    <?php if ($model->project_name): ?><tr><th>Project / site</th><td><?= Html::encode($model->project_name) ?></td></tr><?php endif; ?>
                    <tr><th>Service</th><td><?= Html::encode(str_replace("\n", ', ', (string) $model->services) ?: '–') ?></td></tr>
                    <?php if ($model->topics): ?><tr><th>Topics</th><td><?= Html::encode(str_replace("\n", ', ', $model->topics)) ?></td></tr><?php endif; ?>
                    <?php if ($model->branch): ?><tr><th>Branch / source</th><td><?= Html::encode($model->branch) ?></td></tr><?php endif; ?>
                    <tr><th>Went to Google</th><td><?= $model->google_clicked ? '<span class="ui-pill tone-success">Yes</span>' : 'No' ?></td></tr>
                    <?php if ($model->request): ?><tr><th>From</th><td>Personal link sent <?= date('d M Y', strtotime($model->request->created_at)) ?> via <?= Html::encode($model->request->channel) ?></td></tr><?php endif; ?>
                </table>
                <div class="card-body border-top">
                    <h6 class="text-muted text-uppercase small mb-2">Message</h6>
                    <p class="mb-0" style="white-space:pre-line"><?= Html::encode($model->message ?: '(No message written)') ?></p>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header ui-section">Follow-up</div>
                <div class="card-body">
                    <?php if ($canUpdate): ?>
                        <?php $form = ActiveForm::begin(['action' => ['update', 'id' => $model->id], 'options' => ['class' => 'ui-form']]); ?>
                        <?= $form->field($model, 'status')->widget(Select2::class, ['data' => Reviews::STATUSES, 'size' => Select2::SMALL,
                            'pluginOptions' => ['width' => '100%', 'minimumResultsForSearch' => -1]]) ?>
                        <?= $form->field($model, 'staff_notes')->textarea(['rows' => 7, 'class' => 'form-control form-control-sm',
                            'placeholder' => 'e.g. Called the customer on 28 Nov, site visit booked for Monday.']) ?>
                        <button class="btn btn-primary btn-sm"><i class="fas fa-check me-1"></i>Save</button>
                        <?php ActiveForm::end(); ?>
                    <?php else: ?>
                        <p class="mb-1"><b>Status:</b> <?= Html::encode($model->getStatusLabel()) ?></p>
                        <p class="mb-0" style="white-space:pre-line"><?= Html::encode($model->staff_notes ?: 'No notes yet.') ?></p>
                    <?php endif; ?>
                    <?php if ($model->updated_at): ?><p class="small text-muted mt-3 mb-0">Last updated <?= date('d M Y, h:i a', strtotime($model->updated_at)) ?></p><?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
