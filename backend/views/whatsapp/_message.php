<?php
/**
 * One chat bubble.
 *
 * @var \backend\models\WhatsappMessage $m
 */

use backend\models\Lead;
use yii\bootstrap5\Html;

$out   = $m->isOutgoing();
$ticks = [
    'sent'      => ['fa-check', 'Sent'],
    'delivered' => ['fa-check-double', 'Delivered'],
    'read'      => ['fa-check-double is-read', 'Read'],
    'failed'    => ['fa-triangle-exclamation is-failed', 'Not sent'],
];
[$tickIcon, $tickLabel] = $ticks[$m->status] ?? $ticks['sent'];
?>
<div class="wa-msg <?= $out ? 'is-out' : 'is-in' ?><?= $m->status === 'failed' ? ' is-failed' : '' ?>" data-id="<?= (int)$m->id ?>">
    <div class="wa-bubble">
        <?php if ($m->template): ?><div class="wa-tpl"><i class="fas fa-file-lines me-1"></i>Template · <?= Html::encode($m->template) ?></div><?php endif; ?>
        <div class="wa-text"><?= nl2br(Html::encode((string)$m->body)) ?></div>
        <div class="wa-meta">
            <?php if ($out && $m->createdBy): ?><span><?= Html::encode(Lead::userLabel($m->createdBy)) ?> ·</span><?php endif; ?>
            <span title="<?= Html::encode($m->created_at) ?>"><?= Html::encode(date('d M, h:i a', strtotime($m->created_at))) ?></span>
            <?php if ($out): ?><i class="fas <?= $tickIcon ?> wa-tick" title="<?= $tickLabel ?>" data-status="<?= Html::encode($m->status) ?>"></i><?php endif; ?>
        </div>
        <?php if ($m->status === 'failed' && $m->error): ?><div class="wa-error"><?= Html::encode($m->error) ?></div><?php endif; ?>
    </div>
</div>
