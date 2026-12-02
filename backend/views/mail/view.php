<?php
/**
 * One email from the history, exactly as sent.
 *
 * @var \yii\web\View $this
 * @var \backend\models\EmailLog $model
 */

use common\components\UserAccess;
use yii\helpers\Html;

$this->title = $model->subject;
$this->params['breadcrumbs'] = [['label' => 'Mail history', 'url' => ['index']], 'Email #' . $model->id];
[$st, $tone] = $model->getStatusPill();
$doc = match ($model->related_type) {
    'invoice'   => ['Invoice', ['/invoice/view', 'id' => $model->related_id], 'receipt'],
    'quotation' => ['Quotation', ['/client-quotation/view', 'id' => $model->related_id], 'file-signature'],
    'client'    => ['Client', ['/client/view', 'id' => $model->related_id], 'user'],
    default     => null,
};
$canSend = UserAccess::checkAccess('mail/send') && $model->related_type && $model->related_id;
?>
<div class="ui-page mail-view">
    <div class="ui-head">
        <div>
            <h1><?= Html::encode($model->subject) ?></h1>
            <div class="ui-sub"><?= Html::encode($model->getPurposeLabel()) ?> · <?= date('d M Y, h:i a', strtotime($model->created_at)) ?> · by <?= Html::encode($model->sender->username ?? '–') ?></div>
        </div>
        <div class="ui-actions">
            <?php if ($canSend): ?>
                <?= Html::a('<i class="fas fa-paper-plane me-1"></i>Send again', ['send', 'type' => $model->related_type, 'id' => $model->related_id, 'purpose' => $model->purpose], ['class' => 'btn btn-outline-primary btn-sm', 'encode' => false]) ?>
            <?php endif; ?>
            <?= Html::a('<i class="fas fa-arrow-left me-1"></i>Mail history', ['index'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
        </div>
    </div>

    <?php if ($model->status === 'failed'): ?>
        <div class="alert alert-danger"><i class="fas fa-triangle-exclamation me-1"></i>Not sent: <?= Html::encode($model->error) ?></div>
    <?php elseif ($model->status === 'saved'): ?>
        <div class="alert alert-warning"><i class="fas fa-circle-info me-1"></i>Email was not set up when this was sent, so it was only saved on the server.</div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card">
                <table class="table ui-detail mb-0">
                    <tr><th style="width:120px">To</th><td><?= Html::encode($model->to_email) ?></td></tr>
                    <?php if ($model->cc): ?><tr><th>CC</th><td><?= Html::encode($model->cc) ?></td></tr><?php endif; ?>
                    <tr><th>Subject</th><td><?= Html::encode($model->subject) ?></td></tr>
                    <tr><th>Status</th><td><span class="ui-pill tone-<?= $tone ?>"><?= Html::encode($st) ?></span></td></tr>
                    <?php if ($doc): ?><tr><th>For</th><td><?= Html::a('<i class="fas fa-' . $doc[2] . ' me-1"></i>' . $doc[0], $doc[1], ['encode' => false]) ?><?= $model->client ? ' · ' . Html::encode($model->client->client_name) : '' ?></td></tr><?php endif; ?>
                </table>
                <div class="card-body border-top"><div style="white-space:pre-line"><?= Html::encode($model->body) ?></div></div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header ui-section"><span><i class="fas fa-paperclip me-2 text-primary"></i>Attachments</span></div>
                <?php if ($files = $model->attachmentList()): ?>
                <ul class="gd-list">
                    <?php foreach ($files as $n => $a): ?>
                        <li><span class="gd-av gd-tone-neutral"><i class="fas fa-file<?= str_contains((string) ($a['type'] ?? ''), 'pdf') ? '-pdf' : '' ?>"></i></span>
                            <span class="gd-li-main"><?= Html::a(Html::encode($a['name']), ['attachment', 'id' => $model->id, 'n' => $n], ['class' => 'gd-li-title', 'target' => '_blank', 'data-pjax' => 0]) ?>
                                <span class="gd-li-sub"><?= number_format(($a['size'] ?? 0) / 1024, 0) ?> KB</span></span></li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?><div class="gd-empty"><i class="fas fa-paperclip"></i>No attachments.</div><?php endif; ?>
            </div>
        </div>
    </div>
</div>
