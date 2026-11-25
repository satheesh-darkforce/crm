<?php
/**
 * Activity timeline card (items from backend\components\SalesFlow::timeline()).
 *
 * @var array  $items  [['ts', 'icon', 'tone', 'title', 'detail', 'url'], …] newest first
 * @var string|null $title
 */

use yii\bootstrap5\Html;

$items = $items ?? [];
$day = function (int $ts): string {
    $d = date('Y-m-d', $ts);
    return $d === date('Y-m-d') ? 'Today' : ($d === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('d M Y', $ts));
};
?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header ui-section"><span><i class="fas fa-stream me-2 text-primary"></i><?= Html::encode($title ?? 'Activity') ?></span></div>
    <div class="card-body">
        <?php if (!$items): ?>
            <div class="gd-empty"><i class="fas fa-stream"></i>No activity yet.</div>
        <?php else: ?>
        <ol class="gd-timeline">
            <?php $last = null; foreach ($items as $it):
                $label = $day($it['ts']); ?>
                <?php if ($label !== $last): $last = $label; ?><li class="gd-tl-day"><?= Html::encode($label) ?></li><?php endif; ?>
                <li class="gd-tl-item">
                    <span class="gd-tl-dot tone-<?= Html::encode($it['tone']) ?>"><i class="fas fa-<?= Html::encode($it['icon']) ?>"></i></span>
                    <div class="gd-tl-body">
                        <div class="gd-tl-title"><?= $it['url'] ? Html::a(Html::encode($it['title']), $it['url']) : Html::encode($it['title']) ?></div>
                        <?php if ($it['detail'] !== ''): ?><div class="gd-tl-detail"><?= Html::encode($it['detail']) ?></div><?php endif; ?>
                    </div>
                    <time class="gd-tl-time" datetime="<?= date('c', $it['ts']) ?>"><?= date('h:i a', $it['ts']) ?></time>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </div>
</div>
