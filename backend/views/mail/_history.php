<?php
/**
 * Mail history card (for one document or client).
 *
 * @var \backend\models\EmailLog[] $items
 * @var string|null $title
 * @var array|null  $allUrl  link to the full history list
 */

use common\components\UserAccess;
use yii\helpers\Html;

$canView = UserAccess::checkAccess('mail/index');
?>
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-clock-rotate-left me-2 text-primary"></i><?= Html::encode($title ?? 'Emails') ?><?= $items ? ' (' . count($items) . ')' : '' ?></span>
        <?php if (!empty($allUrl) && $canView && $items): ?><?= Html::a('All <i class="fas fa-arrow-right ms-1"></i>', $allUrl, ['class' => 'small', 'encode' => false]) ?><?php endif; ?>
    </div>
    <?php if ($items): ?>
    <ul class="gd-list">
        <?php foreach ($items as $m): [$st, $tone] = $m->getStatusPill(); ?>
        <li>
            <span class="gd-av gd-tone-<?= $tone ?>"><i class="fas fa-<?= $m->status === 'failed' ? 'triangle-exclamation' : 'envelope' ?>"></i></span>
            <span class="gd-li-main">
                <?= $canView ? Html::a(Html::encode($m->subject), ['/mail/view', 'id' => $m->id], ['class' => 'gd-li-title']) : '<span class="gd-li-title">' . Html::encode($m->subject) . '</span>' ?>
                <span class="gd-li-sub"><?= Html::encode($m->getPurposeLabel()) ?> · <?= Html::encode($m->to_email) ?> · <?= date('d M Y, h:i a', strtotime($m->created_at)) ?><?= $m->attachmentList() ? ' · <i class="fas fa-paperclip"></i> ' . count($m->attachmentList()) : '' ?></span>
            </span>
            <span class="gd-li-side"><span class="ui-pill tone-<?= $tone ?>" <?= $m->error ? 'title="' . Html::encode($m->error) . '"' : '' ?>><?= Html::encode($m->status === 'saved' ? 'Saved only' : $st) ?></span></span>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php else: ?>
        <div class="gd-empty"><i class="fas fa-envelope-open"></i>No emails sent yet.</div>
    <?php endif; ?>
</div>
