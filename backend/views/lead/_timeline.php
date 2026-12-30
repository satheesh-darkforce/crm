<?php
/**
 * Timeline popup body (LeadController::actionTimeline), oldest first, grouped by day.
 *
 * @var \yii\web\View          $this
 * @var \backend\models\Lead   $lead
 * @var array[]                $events  LeadTimeline::build()
 */

use common\components\UserAccess;
use yii\bootstrap5\Html;
use yii\helpers\Url;

if (!$events) {
    echo $this->render('@backend/views/_ui/_empty', ['icon' => 'stream', 'title' => 'Nothing on the timeline yet', 'small' => true]);
    return;
}

$first = reset($events)['at'];
$last  = end($events)['at'];
$days  = [];
foreach ($events as $e) {
    $days[date('Y-m-d', strtotime($e['at']))][] = $e;
}
$canOpen = fn(?array $url) => $url && UserAccess::checkAccess(ltrim($url[0], '/'));
?>
<div class="lt">
    <div class="lt-sum">
        <?= count($events) ?> event<?= count($events) === 1 ? '' : 's' ?>
        · <?= Html::encode(date('d M Y', strtotime($first))) ?> to <?= Html::encode(date('d M Y', strtotime($last))) ?>
    </div>
    <?php foreach ($days as $day => $list): ?>
        <div class="lt-day">
            <div class="lt-date"><?= Html::encode(date('D, d M Y', strtotime($day))) ?></div>
            <ol class="lt-list">
                <?php foreach ($list as $e):
                    $time = date('H:i:s', strtotime($e['at'])) === '00:00:00' ? '' : date('h:i a', strtotime($e['at'])); ?>
                    <li class="lt-item tone-<?= Html::encode($e['tone']) ?>">
                        <span class="lt-dot" aria-hidden="true"><i class="fas fa-<?= Html::encode($e['icon']) ?>"></i></span>
                        <div class="lt-body">
                            <div class="lt-head">
                                <span class="lt-title"><?= $canOpen($e['url'])
                                    ? Html::a(Html::encode($e['title']), Url::to($e['url']), ['target' => '_blank', 'rel' => 'noopener'])
                                    : Html::encode($e['title']) ?></span>
                                <span class="lt-time"><?= $time ?: '' ?></span>
                            </div>
                            <?php if ($e['text'] !== ''): ?><div class="lt-text"><?= nl2br(Html::encode($e['text'])) ?></div><?php endif; ?>
                            <?php if ($e['by'] !== ''): ?><div class="lt-by">by <?= Html::encode($e['by']) ?></div><?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    <?php endforeach; ?>
</div>
