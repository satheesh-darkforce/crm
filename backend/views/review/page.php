<?php
/**
 * Review page settings + share link / QR (ReviewHub client_form.php + share_panel).
 *
 * @var \yii\web\View $this
 * @var \backend\models\ReviewPage $model
 */

use backend\components\Reviews;
use yii\bootstrap5\ActiveForm;
use yii\helpers\Html;

$isNew = $model->isNewRecord;
$this->title = $isNew ? 'Add review page' : $model->name;
$this->params['breadcrumbs'] = [['label' => 'Reviews', 'url' => ['index']], ['label' => 'Review pages', 'url' => ['pages']], $isNew ? 'Add' : $model->name];
$in = fn(string $ph = '', array $x = []) => ['class' => 'form-control form-control-sm', 'placeholder' => $ph] + $x;
$this->registerJsFile('https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js', ['position' => \yii\web\View::POS_END]);
$this->registerJsFile('@web/js/review-admin.js?v=' . (@filemtime(Yii::getAlias('@webroot/js/review-admin.js')) ?: 1), ['position' => \yii\web\View::POS_END]);
$logo = $isNew ? '' : Reviews::logoUrl($model);
?>
<div class="ui-page review-page-form">
    <div class="ui-head">
        <div>
            <h1><?= Html::encode($this->title) ?></h1>
            <div class="ui-sub">Branding, services, Google review link and complaint alerts</div>
        </div>
        <div class="ui-actions">
            <?php if (!$isNew): ?>
                <?= Html::a('<i class="fas fa-up-right-from-square me-1"></i>Open page', Reviews::link($model), ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false, 'target' => '_blank', 'rel' => 'noopener']) ?>
            <?php endif; ?>
            <?= Html::a('<i class="fas fa-arrow-left me-1"></i>Review pages', ['pages'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
        </div>
    </div>

    <div class="row g-3">
        <div class="<?= $isNew ? 'col-12' : 'col-xl-7' ?>">
            <?php $form = ActiveForm::begin(['options' => ['enctype' => 'multipart/form-data', 'class' => 'ui-form']]); ?>
            <?= $form->errorSummary($model, ['class' => 'alert alert-danger']) ?>
            <div class="card mb-3">
                <div class="card-header ui-section">Business</div>
                <div class="card-body row g-3">
                    <div class="col-md-6"><?= $form->field($model, 'name')->textInput($in('e.g. Green Divine', ['maxlength' => 150])) ?></div>
                    <div class="col-md-6"><?= $form->field($model, 'slug')->textInput($in('e.g. green-divine', ['maxlength' => 80, 'pattern' => '[a-z0-9-]+']))
                        ->hint('Used in the link: …/review-page/view?c=<b>link-name</b>') ?></div>
                    <div class="col-12"><?= $form->field($model, 'tagline')->textInput($in('Shown at the bottom of the review page', ['maxlength' => 200])) ?></div>
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header ui-section">Look</div>
                <div class="card-body row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="rv-logo">Logo <small class="text-muted">(PNG, JPG or WebP, under 2 MB)</small></label>
                        <input type="file" name="logo" id="rv-logo" class="form-control form-control-sm" accept="image/png,image/jpeg,image/webp">
                        <?php if ($model->hasErrors('logo_path')): ?><div class="text-danger small mt-1"><?= Html::encode($model->getFirstError('logo_path')) ?></div><?php endif; ?>
                        <?php if ($logo): ?>
                            <div class="d-flex align-items-center gap-2 mt-2"><img src="<?= Html::encode($logo) ?>" alt="Current logo" style="max-height:48px;max-width:140px">
                                <label class="form-check small mb-0"><input type="checkbox" name="remove_logo" value="1" class="form-check-input"> Remove logo</label></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3 col-6"><?= $form->field($model, 'color_primary')->input('color', ['class' => 'form-control form-control-sm form-control-color w-100']) ?></div>
                    <div class="col-md-3 col-6"><?= $form->field($model, 'color_accent')->input('color', ['class' => 'form-control form-control-sm form-control-color w-100']) ?></div>
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header ui-section">Review page content</div>
                <div class="card-body row g-3">
                    <div class="col-md-6"><?= $form->field($model, 'services')->textarea($in('One per line', ['rows' => 6]))->hint('One per line — customers tick what you did for them.') ?></div>
                    <div class="col-md-6"><?= $form->field($model, 'topics')->textarea($in(Reviews::DEFAULT_TOPICS, ['rows' => 6]))->hint('One per line — happy customers tap these to start their review.') ?></div>
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header ui-section">Google and alerts</div>
                <div class="card-body row g-3">
                    <div class="col-12"><?= $form->field($model, 'google_url')->input('url', $in('https://g.page/r/…/review', ['maxlength' => 500]))
                        ->hint('In Google Business Profile choose “Ask for reviews” and copy the link. 4–5 star customers are sent here.') ?></div>
                    <div class="col-md-6"><?= $form->field($model, 'alert_email')->input('email', $in('owner@greendivine.in', ['maxlength' => 255]))
                        ->hint('An email is sent here for every 1–3 star rating.') ?></div>
                    <div class="col-12">
                        <?= $form->field($model, 'google_for_all')->checkbox()->hint('Recommended by Google’s review policy: unhappy customers may also post on Google if they want.') ?>
                        <?= $form->field($model, 'active')->checkbox()->hint('Switch off to close this review page.') ?>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2 mb-3">
                <button class="btn btn-primary btn-sm"><i class="fas fa-check me-1"></i><?= $isNew ? 'Create review page' : 'Save' ?></button>
                <?php if (!$isNew): ?>
                    <?= Html::a('Remove page', ['page-delete', 'id' => $model->id], ['class' => 'btn btn-outline-danger btn-sm ms-auto',
                        'data' => ['method' => 'post', 'confirm' => 'Remove this review page? Its link stops working; reviews already received stay in the list.']]) ?>
                <?php endif; ?>
            </div>
            <?php ActiveForm::end(); ?>
        </div>

        <?php if (!$isNew): $link = Reviews::link($model); ?>
        <div class="col-xl-5">
            <div class="card rv-share" style="position:sticky;top:90px">
                <div class="card-header ui-section">Review link and QR code</div>
                <div class="card-body">
                    <p class="small text-muted">Print the QR code on visiting cards, banners and site boards, or send the link on WhatsApp.</p>
                    <div class="input-group input-group-sm mb-3">
                        <input id="rv-link" class="form-control form-control-sm" readonly value="<?= Html::encode($link) ?>">
                        <button type="button" class="btn btn-outline-secondary" data-rv-copy="#rv-link"><i class="fas fa-copy me-1"></i>Copy</button>
                    </div>
                    <div class="d-flex flex-wrap gap-3 align-items-start">
                        <div id="rv-qr" data-link="<?= Html::encode($link) ?>" class="rv-qr"></div>
                        <div class="flex-grow-1" style="min-width:180px">
                            <label class="form-label" for="rv-branch">Branch or source <small class="text-muted">(optional)</small></label>
                            <input id="rv-branch" class="form-control form-control-sm" placeholder="e.g. whitefield-site, visiting-card">
                            <div class="form-text mb-2">Adds a label so you can see where each review came from.</div>
                            <button type="button" class="btn btn-primary btn-sm" id="rv-qr-download"><i class="fas fa-download me-1"></i>Download QR (PNG)</button>
                        </div>
                    </div>
                    <?php if (!Reviews::httpsUrl($model->google_url)): ?>
                        <div class="alert alert-warning small mt-3 mb-0"><i class="fas fa-triangle-exclamation me-1"></i>Add your Google review link so happy customers are sent to Google.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
