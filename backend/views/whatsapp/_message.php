<?php
/**
 * One chat bubble.
 *
 * @var \backend\models\WhatsappMessage $m
 */

use backend\models\Lead;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$out   = $m->isOutgoing();
$ticks = [
    'sent'      => ['fa-check', 'Sent'],
    'delivered' => ['fa-check-double', 'Delivered'],
    'read'      => ['fa-check-double is-read', 'Read'],
    'failed'    => ['fa-triangle-exclamation is-failed', 'Not sent'],
];
[$tickIcon, $tickLabel] = $ticks[$m->status] ?? $ticks['sent'];

// Files: the bubble shows the file itself; the text is only the caption (body minus "[Type] name").
$media = $m->hasMedia();
$text  = (string)$m->body;
if ($media) {
    $text = trim(preg_replace('/^\[[^\]]+\]\s*/', '', $text));
    if ($m->media_name !== null && $m->media_name !== '') {
        $text = trim(preg_replace('/\s*' . preg_quote($m->media_name, '/') . '$/u', '', $text));
    }
    $src  = Url::to(['/whatsapp/media', 'id' => $m->id]);
    $down = Url::to(['/whatsapp/media', 'id' => $m->id, 'download' => 1]);
    $name = $m->mediaFileName();
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $icon = match (true) {
        $ext === 'pdf'                                  => ['fa-file-pdf', '#e5252a'],
        in_array($ext, ['doc', 'docx'], true)           => ['fa-file-word', '#2b579a'],
        in_array($ext, ['xls', 'xlsx', 'csv'], true)    => ['fa-file-excel', '#217346'],
        in_array($ext, ['ppt', 'pptx'], true)           => ['fa-file-powerpoint', '#d24726'],
        default                                         => ['fa-file-lines', '#6b7280'],
    };
    $gone = 'this.closest(\'.wa-media\').classList.add(\'is-gone\')';
    // Never downloaded and past WhatsApp's 7 days: it cannot be fetched any more.
    $expired = !$m->mediaFile() && strtotime($m->created_at) < time() - 7 * 86400;
}
?>
<div class="wa-msg <?= $out ? 'is-out' : 'is-in' ?><?= $m->status === 'failed' ? ' is-failed' : '' ?>" data-id="<?= (int)$m->id ?>">
    <div class="wa-bubble">
        <?php if ($m->template): ?><div class="wa-tpl"><i class="fas fa-file-lines me-1"></i>Template · <?= Html::encode($m->template) ?></div><?php endif; ?>
        <?php if ($media): ?>
            <div class="wa-media wa-media-<?= $m->mediaKind() ?><?= $expired ? ' is-gone' : '' ?>">
                <?php if ($m->mediaKind() === 'image'): ?>
                    <a href="<?= $src ?>" target="_blank" rel="noopener" title="Open full size">
                        <img src="<?= $src ?>" alt="<?= Html::encode($text !== '' ? $text : 'Photo') ?>" loading="lazy" onerror="<?= $gone ?>">
                    </a>
                <?php elseif ($m->mediaKind() === 'video'): ?>
                    <video src="<?= $src ?>" controls preload="metadata" onerror="<?= $gone ?>"></video>
                <?php elseif ($m->mediaKind() === 'audio'): ?>
                    <audio src="<?= $src ?>" controls preload="none" onerror="<?= $gone ?>"></audio>
                <?php else: ?>
                    <div class="wa-doc">
                        <i class="fas <?= $icon[0] ?> wa-doc-icon" style="color:<?= $icon[1] ?>"></i>
                        <div class="wa-doc-info">
                            <div class="wa-doc-name" title="<?= Html::encode($name) ?>"><?= Html::encode($name) ?></div>
                            <div class="wa-doc-meta"><?= Html::encode(trim(strtoupper($ext) . ($m->mediaSizeLabel() ? ' · ' . $m->mediaSizeLabel() : ''))) ?></div>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="wa-media-gone"><i class="fas fa-clock-rotate-left me-1"></i>File no longer available — WhatsApp keeps received files for 7 days.</div>
                <div class="wa-media-actions">
                    <?php if ($m->mediaKind() === 'document' && $ext === 'pdf'): ?><a href="<?= $src ?>" target="_blank" rel="noopener"><i class="fas fa-up-right-from-square me-1"></i>Open</a><?php endif; ?>
                    <a href="<?= $down ?>"><i class="fas fa-download me-1"></i>Download</a>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($text !== ''): ?><div class="wa-text"><?= nl2br(Html::encode($text)) ?></div><?php endif; ?>
        <div class="wa-meta">
            <?php if ($out && $m->createdBy): ?><span><?= Html::encode(Lead::userLabel($m->createdBy)) ?> ·</span><?php endif; ?>
            <span title="<?= Html::encode($m->created_at) ?>"><?= Html::encode(date('d M, h:i a', strtotime($m->created_at))) ?></span>
            <?php if ($out): ?><i class="fas <?= $tickIcon ?> wa-tick" title="<?= $tickLabel ?>" data-status="<?= Html::encode($m->status) ?>"></i><?php endif; ?>
        </div>
        <?php if ($m->status === 'failed' && $m->error): ?><div class="wa-error"><?= Html::encode($m->error) ?></div><?php endif; ?>
    </div>
</div>
