<?php

/** @var yii\web\View $this */
/** @var backend\models\ClientQuotation $model */
/** @var backend\models\ClientQuotationFile $fileModel */
/** @var array $clientOptions */
/** @var array $userOptions */
/** @var int   $quotenum */
/** @var array $lines */
/** @var array $lineErrors */
/** @var \backend\models\Lead|null $fromLead */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Add Quotation';

$backUrl = Url::to(['index']);
?>

<div class="ui-page client-quotation-form">
<div class="ui-head">
    <div>
        <h1>Add quotation</h1>
        <div class="ui-sub">Quote a client; the number is assigned when you save.</div>
    </div>
    <div class="ui-actions"><?= Html::a('<i class="fas fa-arrow-left me-1"></i>Back', $backUrl, [
        'class'   => 'btn btn-outline-secondary btn-sm', 'encode' => false,
        'onclick' => 'event.preventDefault(); window.location.replace(this.href); return false;',
    ]) ?></div>
</div>

<?php if (!empty($fromLead)): ?>
<div class="alert alert-info d-flex flex-wrap align-items-center gap-2" role="status">
    <i class="fas fa-bolt"></i>
    <span>For lead <?= Html::a(Html::encode($fromLead->client_name), ['/lead/view', 'id' => $fromLead->id], ['class' => 'fw-semibold']) ?>.
    <?= !empty($lines) ? 'Items are suggested from the products of interest' . ($fromLead->site_area ? ' and the site area (' . Html::encode($fromLead->getAreaLabel()) . ')' : '') . ' — check the quantities and prices.' : 'Add the items; the lead moves to "Gave Quotation" when you save.' ?></span>
</div>
<?php endif; ?>

<?= $this->render('_form', [
    'model' => $model,
    'fileModel' => $fileModel,
    'clientOptions' => $clientOptions,
    'userOptions' => $userOptions,
    'showFile' => true,
    'quotenum' => $quotenum,
    'requireOfficialContactBeforeCreate' => true,
    'lines' => $lines ?? [],
    'lineErrors' => $lineErrors ?? [],
]) ?>
</div>
