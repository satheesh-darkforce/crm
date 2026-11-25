<?php
/** @var \yii\web\View $this */
/** @var \backend\models\LeaveRequests $model */
/** @var \backend\models\Developer[] $developers */
/** @var bool $isAdmin */
/** @var \backend\models\Developer|null $selfDeveloper */

use yii\bootstrap5\Html;

$this->title = $isAdmin ? 'Add Leave Request' : 'Request Leave';
?>
<div class="ui-page leave-create">
    <div class="ui-head">
        <div>
            <h1><?= Html::encode($this->title) ?></h1>
            <div class="ui-sub"><?= $isAdmin ? 'Record leave on behalf of an employee — it goes to Leave Requests for approval.' : 'Your manager will approve or reject it — you can follow it in My Leave Requests.' ?></div>
        </div>
        <div class="ui-actions">
            <?= Html::a('<i class="fas fa-arrow-left"></i> Back', $isAdmin ? ['index'] : ['my-requests'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
        </div>
    </div>

    <?= $this->render('_form', [
        'model'         => $model,
        'developers'    => $developers,
        'isAdmin'       => $isAdmin,
        'selfDeveloper' => $selfDeveloper,
        'submitLabel'   => $isAdmin ? 'Add leave request' : 'Send request',
    ]) ?>
</div>
