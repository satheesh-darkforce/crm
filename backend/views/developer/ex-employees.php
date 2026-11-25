<?php
/** @var \yii\web\View $this */
/** @var \yii\data\ActiveDataProvider $dataProvider */
/** @var array $tabCounts */

use backend\controllers\DeveloperController;
use common\components\UserAccess;
use yii\bootstrap5\Html;
use yii\helpers\Url;
use yii\widgets\LinkPager;

$this->title = 'Ex-Employees';

$models     = $dataProvider->getModels();
$pagination = $dataProvider->getPagination();
$total      = $dataProvider->getTotalCount();

$canUpdate     = UserAccess::checkAccess('developer/update');
$canReactivate = UserAccess::checkAccess('developer/reactivate');
?>

<div class="ui-page ex-employees-index">
    <div class="ui-head">
        <div>
            <h1>Ex-Employees</h1>
            <div class="ui-sub">People who have left — their history is kept and they can be reactivated.</div>
        </div>
        <div class="ui-actions">
            <?= Html::a('<i class="fas fa-file-excel me-1"></i>Export', ['export-ex-employees'], ['class' => 'btn btn-sm btn-outline-success', 'encode' => false, 'title' => 'Download ex-employees as Excel']) ?>
        </div>
    </div>

    <?= $this->render('_list-filters', ['current' => 'ex', 'tabCounts' => $tabCounts]) ?>

    <!-- Table -->
    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table list-table mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th>Employee</th>
                        <th>Designation</th>
                        <th>Emp Code</th>
                        <th>Mobile</th>
                        <th>Joined</th>
                        <th>Relieved</th>
                        <th class="text-end" style="width:60px">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($models)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-5">No ex-employees found.</td></tr>
                <?php else: ?>
                    <?php foreach ($models as $i => $dev): ?>
                    <tr>
                        <td class="text-muted"><?= $pagination ? ($pagination->getOffset() + $i + 1) : ($i + 1) ?></td>
                        <td>
                            <a href="<?= Url::to(['view', 'id' => $dev->id]) ?>"
                               class="fw-semibold text-decoration-none text-secondary">
                                <?= Html::encode($dev->developer_name) ?>
                            </a>
                            <?php if ($dev->email_id): ?>
                                <div class="text-muted" style="font-size:.75rem"><?= Html::encode($dev->email_id) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-muted small"><?= Html::encode($dev->designation ?? '—') ?></td>
                        <td>
                            <span class="badge bg-light text-dark border font-monospace">
                                <?= Html::encode($dev->emp_code ?: '—') ?>
                            </span>
                        </td>
                        <td class="text-muted small"><?= Html::encode($dev->mobile ?? '—') ?></td>
                        <td class="text-muted small">
                            <?= $dev->doj ? date('d M Y', strtotime($dev->doj)) : '—' ?>
                        </td>
                        <td class="text-muted small">
                            <?= $dev->dor ? date('d M Y', strtotime($dev->dor)) : '—' ?>
                        </td>
                        <td class="text-end">
                            <div class="dropdown">
                                <button class="btn btn-sm btn-light border act-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions">&#8942;</button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><?= Html::a('<i class="fas fa-eye me-2"></i>View', ['view', 'id' => $dev->id], ['class' => 'dropdown-item', 'encode' => false]) ?></li>
                                    <?php if ($canUpdate): ?>
                                    <li><?= Html::a('<i class="fas fa-pen me-2"></i>Edit', ['update', 'id' => $dev->id], ['class' => 'dropdown-item', 'encode' => false]) ?></li>
                                    <?php endif; ?>
                                    <?php if ($canReactivate): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><button type="button" class="dropdown-item text-success" data-bs-toggle="modal" data-bs-target="#reactivateModal"
                                        data-id="<?= $dev->id ?>" data-name="<?= Html::encode($dev->developer_name) ?>"
                                        data-username="<?= Html::encode($dev->user->username ?? '') ?>"
                                        data-needs-login="<?= !$dev->user || DeveloperController::isRetiredUsername($dev->user->username) ? '1' : '0' ?>"><i class="fas fa-user-check me-2"></i>Reactivate</button></li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($pagination && $pagination->pageCount > 1): ?>
        <div class="card-footer bg-white border-top-0 d-flex justify-content-between align-items-center py-2">
            <small class="text-muted">Showing <?= $pagination->getOffset() + 1 ?>–<?= min($pagination->getOffset() + $pagination->pageSize, $total) ?> of <?= $total ?></small>
            <?= LinkPager::widget(['pagination' => $pagination, 'options' => ['class' => 'pagination mb-0'],
                'firstPageLabel' => '«', 'lastPageLabel' => '»', 'prevPageLabel' => '‹', 'nextPageLabel' => '›', 'maxButtonCount' => 7]) ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canReactivate): ?>
<?= $this->render('_status-modals', ['return' => 'index']) ?>
<?php endif; ?>
