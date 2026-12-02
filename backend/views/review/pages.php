<?php
/**
 * Review pages (ReviewHub clients.php).
 *
 * @var \yii\web\View $this
 * @var \backend\models\ReviewPage[] $pages
 * @var array $stats  page id => [n, avg, open]
 */

use backend\components\Reviews;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Review pages';
$this->params['breadcrumbs'] = [['label' => 'Reviews', 'url' => ['index']], $this->title];
?>
<div class="ui-page review-pages">
    <div class="ui-head">
        <div>
            <h1>Review pages</h1>
            <div class="ui-sub">The page customers open from your link, QR code or WhatsApp message</div>
        </div>
        <div class="ui-actions"><?= Html::a('<i class="fas fa-plus me-1"></i>Add review page', ['page-create'], ['class' => 'btn btn-primary btn-sm', 'encode' => false]) ?></div>
    </div>

    <div class="card">
        <?php if ($pages): ?>
        <div class="table-responsive"><table class="table ui-table stack mb-0">
            <thead><tr><th>Page</th><th>Link</th><th class="text-end">Reviews</th><th class="text-end">Avg rating</th><th class="text-end">Open complaints</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($pages as $p): $st = $stats[$p->id] ?? ['n' => 0, 'avg' => null, 'open' => 0]; $link = Reviews::link($p); ?>
                <tr>
                    <td class="cell-title"><?= Html::a(Html::encode($p->name), ['page-update', 'id' => $p->id], ['class' => 'text-reset text-decoration-none']) ?>
                        <?= $p->active ? '' : ' <span class="ui-pill tone-neutral">Off</span>' ?>
                        <?php if (!Reviews::httpsUrl($p->google_url)): ?><div class="small text-warning-emphasis"><i class="fas fa-triangle-exclamation me-1"></i>No Google review link yet</div><?php endif; ?></td>
                    <td class="small" data-label="Link"><a href="<?= Html::encode($link) ?>" target="_blank" rel="noopener"><?= Html::encode(preg_replace('#^https?://#', '', $link)) ?></a></td>
                    <td class="text-end" data-label="Reviews"><?= (int) $st['n'] ?></td>
                    <td class="text-end" data-label="Avg rating"><?= $st['n'] ? number_format((float) $st['avg'], 1) : '–' ?></td>
                    <td class="text-end" data-label="Open complaints"><?= (int) $st['open'] ? Html::a('<span class="ui-pill tone-danger">' . (int) $st['open'] . '</span>', ['feedback', 'page_id' => $p->id, 'rating' => 'low', 'status' => 'open'], ['encode' => false]) : '0' ?></td>
                    <td class="cell-actions text-end"><?= Html::a('<i class="fas fa-pen me-1"></i>Edit &amp; QR', ['page-update', 'id' => $p->id], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php else: ?>
            <div class="gd-empty"><i class="fas fa-qrcode"></i>No review page yet. <?= Html::a('Add one', ['page-create']) ?> to start collecting reviews.</div>
        <?php endif; ?>
    </div>
</div>
