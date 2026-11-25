<?php
/** @var \yii\web\View $this */
/** @var \backend\models\LeaveRequests $model */
/** @var \backend\models\Developer[] $developers */
/** @var bool $isAdmin */

use yii\bootstrap5\Html;

$this->title = 'Edit Leave Request';
?>
<div class="ui-page leave-update">
    <div class="ui-head">
        <div>
            <h1><?= Html::encode($this->title) ?></h1>
            <div class="ui-sub">Only requests that are still waiting for approval can be edited.</div>
        </div>
        <div class="ui-actions">
            <?= Html::a('<i class="fas fa-arrow-left"></i> Back', $isAdmin ? ['index'] : ['my-requests'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
        </div>
    </div>

    <?= $this->render('_form', [
        'model'         => $model,
        'developers'    => $developers,
        'isAdmin'       => $isAdmin,
        'selfDeveloper' => $isAdmin ? null : $model->developer,
        'submitLabel'   => 'Save changes',
    ]) ?>
</div>
