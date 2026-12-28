<?php
/**
 * Project workspace — layout from the old Green Divine admin panel:
 * side tabs (Summary / Attachments / Hours & invoices / Edit), a status bar,
 * then team, notes, client details, money and payment history.
 *
 * @var \yii\web\View $this
 * @var \backend\models\Project $model
 * @var \backend\models\Project[] $phases
 * @var bool $hasPhases
 * @var array $phaseHours
 * @var \yii\data\ArrayDataProvider $empHoursProvider
 * @var int   $totalEmpSecsAll
 * @var array $invoices
 * @var string $fromDate
 * @var string $toDate
 * @var array $receipts     invoice_receipt rows for this project's invoices
 * @var \backend\models\Developer[] $team
 * @var array $notes        RecordNote::toClient() rows
 * @var \backend\models\ProjectAttachment[] $attachments
 */

use backend\assets\RecordViewAsset;
use backend\components\SafeUpload;
use backend\models\Amc;
use backend\models\InvoiceReceipt;
use backend\models\Project;
use backend\models\RecordNote;
use common\components\UserAccess;
use kartik\date\DatePicker;
use yii\bootstrap5\Html;
use yii\helpers\Json;
use yii\helpers\Url;
use yii\widgets\LinkPager;
use yii\widgets\Pjax;

RecordViewAsset::register($this);
$this->title = 'View Project';

// AMC: only completed projects may start AMC; show "View AMC" when a contract is active.
$isCompleted = (int)$model->project_status === Project::PROJECT_STATUS_COMPLETED;
$amcEnabled  = UserAccess::isAmcEnabled();
$activeAmc   = ($amcEnabled && $isCompleted)
    ? Amc::find()->where(['project_id' => $model->id, 'status' => 1, 'amc_status' => Amc::AMC_ACTIVE])->one()
    : null;
$canStartAmc = $amcEnabled && UserAccess::checkAccess('amc/start');
$canViewAmc  = $amcEnabled && UserAccess::checkAccess('amc/view');
$canUpdate   = UserAccess::checkAccess('project/update');
$canStatus   = UserAccess::checkAccess('project/change-status') && !$model->main_project_id;
$canFiles    = UserAccess::checkAccess('project/upload-attachment');

// seconds → HH:MM (hours can exceed 24)
$hm = fn(int $s): string => $s > 0 ? sprintf('%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60)) : '00:00';
$d  = fn($v) => $v ? date('d M Y', strtotime($v)) : '—';
$rs = fn($v) => '₹' . number_format((float)$v, 2);

$st         = (int)$model->project_status;
$totalPaid  = array_sum(array_column($invoices, 'paid_amount'));
$totalPend  = array_sum(array_column($invoices, 'pending_amount'));
$orderCost  = (float)$model->total_estimation_cost;
$balance    = $orderCost > 0 ? $orderCost - $totalPaid : $totalPend;
$estSecs    = (int)$model->total_estimation_hours;
$hasRange   = $fromDate !== '' || $toDate !== '';

$client = $model->client;
$phone  = preg_replace('/\D/', '', (string)($client->phone ?? ''));
$dial   = strlen($phone) === 10 ? '91' . $phone : $phone;

$statusTone = [
    Project::PROJECT_STATUS_IN_PROGRESS => 'progress',
    Project::PROJECT_STATUS_WAITING     => 'waiting',
    Project::PROJECT_STATUS_COMPLETED   => 'completed',
    Project::PROJECT_STATUS_HOLD        => 'hold',
];
$teamTones = ['t-blue', 't-amber', 't-teal', 't-green', 't-navy'];

$urls = [
    'addNote'    => Url::to(['/project/add-note']),
    'updateNote' => Url::to(['/project/update-note']),
    'status'     => Url::to(['/project/change-status']),
] + ($canFiles ? [
    'upload'      => Url::to(['/project/upload-attachment']),
    'deleteFile'  => Url::to(['/project/delete-attachment']),
    'deleteParam' => 'attachment_id',
] : []);

$plain = fn($v) => ($v === null || trim((string)$v) === '')
    ? '<span class="rv-v is-empty">—</span>'
    : '<span class="rv-v">' . Html::encode($v) . '</span>';
?>
<div class="ui-page rv-page project-view" data-id="<?= (int)$model->id ?>"
     data-urls="<?= Html::encode(Json::encode($urls)) ?>"
     data-notes="<?= Html::encode(Json::encode($notes)) ?>"
     data-can-start-amc="<?= $canStartAmc ? 1 : 0 ?>">

    <div class="ui-head">
        <div>
            <h1><?= Html::encode($model->title) ?></h1>
            <div class="ui-sub">
                Project #<?= (int)$model->id ?> · <?= Html::encode($client->client_name ?? 'No client') ?>
                <?php if (!empty($client->company_name) && $client->company_name !== $client->client_name): ?> · <?= Html::encode($client->company_name) ?><?php endif; ?>
            </div>
        </div>
        <div class="ui-actions">
            <?php if ($dial !== ''): ?>
                <?= Html::a('<i class="fas fa-phone me-1"></i>Call', 'tel:+' . $dial, ['class' => 'btn btn-success btn-sm', 'encode' => false]) ?>
                <?= Html::a('<i class="fab fa-whatsapp me-1"></i>WhatsApp', 'https://wa.me/' . $dial, ['class' => 'btn btn-outline-success btn-sm', 'encode' => false, 'target' => '_blank', 'rel' => 'noopener']) ?>
            <?php endif; ?>
            <?php if ($canUpdate): ?>
                <?= Html::a('<i class="fas fa-pen me-1"></i>Edit', ['update', 'id' => $model->id], ['class' => 'btn btn-outline-primary btn-sm', 'encode' => false]) ?>
            <?php endif; ?>
            <?php if ($activeAmc && $canViewAmc): ?>
                <?= Html::a('<i class="fas fa-file-contract me-1"></i>View AMC', ['/amc/view', 'id' => $activeAmc->id], ['class' => 'btn btn-primary btn-sm', 'encode' => false]) ?>
            <?php elseif ($isCompleted && !$activeAmc && $canStartAmc): ?>
                <button type="button" class="btn btn-primary btn-sm js-start-amc" data-id="<?= $model->id ?>" data-live-date="<?= Html::encode((string)$model->live_updated_date) ?>">
                    <i class="fas fa-play me-1"></i>Start AMC
                </button>
            <?php endif; ?>
            <?= Html::a('<i class="fas fa-arrow-left me-1"></i>Back', ['index'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
        </div>
    </div>

    <!-- Status bar -->
    <div class="rv-bar">
        <div class="rv-bar-meta">
            <span><i class="far fa-calendar me-1"></i>Created <strong><?= $d($model->date) ?></strong></span>
            <span>Live <strong><?= $d($model->live_updated_date) ?></strong></span>
            <?php if ($model->lastupdate): ?><span>Updated <strong><?= $d($model->lastupdate) ?></strong></span><?php endif; ?>
        </div>
        <div class="rv-stages" role="group" aria-label="Project status">
            <?php foreach (Project::statusOptions() as $sv => $label): ?>
                <?php $active = $sv === $st; ?>
                <button type="button" class="rv-stage<?= $active ? ' is-active' : '' ?>" data-status="<?= $sv ?>" data-tone="<?= $statusTone[$sv] ?? 'progress' ?>"
                        aria-pressed="<?= $active ? 'true' : 'false' ?>" <?= !$active && !$canStatus ? 'disabled' : '' ?>><?= Html::encode($label) ?></button>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="row g-3">
        <!-- Side tabs -->
        <div class="col-xl-2">
            <div class="rv-side">
                <div class="card rv-card">
                    <div class="card-body p-2">
                        <nav class="nav rv-tabs" role="tablist" aria-label="Project sections">
                            <a class="nav-link active" id="tab-summary" data-bs-toggle="pill" href="#summary" role="tab" aria-controls="summary" aria-selected="true"><i class="fas fa-binoculars"></i>Summary</a>
                            <a class="nav-link" id="tab-files" data-bs-toggle="pill" href="#files" role="tab" aria-controls="files" aria-selected="false"><i class="fas fa-paperclip"></i>Attachments <span class="rv-tab-count js-files-count"><?= $attachments ? '(' . count($attachments) . ')' : '' ?></span></a>
                            <a class="nav-link" id="tab-hours" data-bs-toggle="pill" href="#hours" role="tab" aria-controls="hours" aria-selected="false"><i class="fas fa-clock"></i>Hours &amp; invoices</a>
                            <?php if ($canUpdate): ?>
                                <?= Html::a('<i class="fas fa-pen"></i>Edit project', ['update', 'id' => $model->id], ['class' => 'nav-link', 'encode' => false]) ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
                <div class="card rv-card">
                    <div class="card-header"><h2>Project</h2></div>
                    <div class="card-body pt-1">
                        <ul class="rv-facts">
                            <li><span>Type</span><strong><?= Html::encode(Project::typeOptions()[(int)$model->project_type] ?? '—') ?></strong></li>
                            <li><span>Industry</span><strong><?= Html::encode(Project::industryOptions()[(int)$model->industry_type] ?? '—') ?></strong></li>
                            <li><span>Est. hours</span><strong><?= $estSecs > 0 ? $hm($estSecs) : '—' ?></strong></li>
                            <li><span>Logged</span><strong><?= $hm($totalEmpSecsAll) ?></strong></li>
                            <?php if ($hasPhases): ?><li><span>Milestones</span><strong><?= count($phases) ?></strong></li><?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-10">
            <div class="tab-content">
                <!-- ── Summary ─────────────────────────────────────────── -->
                <div class="tab-pane fade show active" id="summary" role="tabpanel" aria-labelledby="tab-summary">
                    <div class="card rv-card mb-3">
                        <div class="card-header"><h2>Project assigned to</h2>
                            <?php if ($canUpdate): ?><?= Html::a('Change team', ['update', 'id' => $model->id], ['class' => 'small']) ?><?php endif; ?>
                        </div>
                        <div class="card-body">
                            <?php if ($team): ?>
                                <ul class="rv-team is-row">
                                    <?php foreach ($team as $i => $dev): ?>
                                        <li class="<?= $teamTones[$i % count($teamTones)] ?>">
                                            <span class="rv-k"><?= Html::encode($dev->designation ?? '') ?: 'Team member' ?></span>
                                            <span class="rv-v"><?= Html::encode($dev->developer_name) ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <p class="small text-muted mb-0">No one is assigned to this project yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <!-- Notes -->
                        <div class="col-xxl-8 col-lg-7">
                            <div class="card rv-card h-100">
                                <div class="card-header"><h2>Notes <span class="text-muted fw-normal js-notes-count"></span></h2></div>
                                <div class="card-body">
                                    <div class="rv-quick" role="group" aria-label="Quick notes">
                                        <?php foreach (RecordNote::PROJECT_QUICK as $label => $text): ?>
                                            <button type="button" class="btn btn-sm js-quick-note" data-note="<?= Html::encode($text) ?>" title="<?= Html::encode($text) ?>"><?= Html::encode($label) ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="rv-compose">
                                        <label for="rv-note-input" class="visually-hidden">New note</label>
                                        <textarea id="rv-note-input" class="form-control js-note-input" rows="2" maxlength="<?= RecordNote::MAX_LENGTH ?>" placeholder="Write a note… (Ctrl+Enter to add)"></textarea>
                                        <button type="button" class="btn btn-primary js-note-add"><i class="fas fa-plus me-1"></i>Add note</button>
                                    </div>
                                    <ul class="rv-notes" aria-live="polite"></ul>
                                    <div class="rv-notes-empty<?= $notes ? ' d-none' : '' ?>"><i class="far fa-comment-dots me-1"></i>No notes yet. Use a quick note or write one above.</div>
                                </div>
                            </div>
                        </div>

                        <!-- Client details + money -->
                        <div class="col-xxl-4 col-lg-5">
                            <div class="card rv-card">
                                <div class="card-header"><h2>Client details</h2>
                                    <?php if ($client && UserAccess::checkAccess('client/view')): ?><?= Html::a('Open client', ['/client/view', 'id' => $client->id], ['class' => 'small']) ?><?php endif; ?>
                                </div>
                                <div class="card-body">
                                    <ul class="rv-info">
                                        <li><span class="rv-k">Name</span><?= $plain($client->client_name ?? '') ?></li>
                                        <li><span class="rv-k">Contact</span><?= $plain(implode(' · ', array_filter([$client->phone ?? '', $client->alt_phone ?? '']))) ?></li>
                                        <li><span class="rv-k">Email</span><?= $plain($client->email_id ?? '') ?></li>
                                        <li class="m-green"><span class="rv-k">Address</span><?= $plain($client->address ?? '') ?></li>
                                        <?php if (!empty($client->contact_person)): ?><li><span class="rv-k">Contact person</span><?= $plain($client->contact_person) ?></li><?php endif; ?>
                                    </ul>
                                    <div class="rv-money mt-3">
                                        <ul class="rv-team">
                                            <li class="t-green"><span class="rv-k">Order cost</span><span class="rv-v"><?= $orderCost > 0 ? $rs($orderCost) : '—' ?></span></li>
                                            <li class="t-green"><span class="rv-k">Amount received</span><span class="rv-v"><?= $rs($totalPaid) ?></span></li>
                                            <li class="<?= $balance > 0.009 ? 't-red' : 't-teal' ?>"><span class="rv-k">Balance</span><span class="rv-v"><?= $rs(max(0, $balance)) ?></span></li>
                                        </ul>
                                    </div>
                                </div>
                            </div>

                            <div class="card rv-card">
                                <div class="card-header"><h2>Payment history</h2>
                                    <?php if (UserAccess::checkAccess('invoice/create')): ?>
                                        <?= Html::a('<i class="fas fa-plus me-1"></i>New invoice', ['/invoice/create'], ['class' => 'btn btn-outline-primary btn-sm', 'encode' => false]) ?>
                                    <?php endif; ?>
                                </div>
                                <div class="card-body pt-1">
                                    <?php if ($receipts): ?>
                                        <ul class="rv-pay">
                                            <?php foreach (array_slice($receipts, 0, 8) as $r): ?>
                                                <li>
                                                    <i class="fas fa-money-bill-wave text-success" aria-hidden="true"></i>
                                                    <div class="flex-grow-1">
                                                        <div class="d-flex justify-content-between gap-2"><span class="rv-pay-amt"><?= $rs($r['amount']) ?></span><?= Html::a(Html::encode($r['invoice_no'] ?: 'Invoice'), ['/invoice/view', 'id' => $r['invoice_id']]) ?></div>
                                                        <div class="rv-pay-sub"><?= $d($r['receipt_date']) ?><?= $r['payment_mode'] ? ' · ' . Html::encode(InvoiceReceipt::modeLabel((int)$r['payment_mode'])) : '' ?><?= $r['receipt_no'] ? ' · ' . Html::encode($r['receipt_no']) : '' ?></div>
                                                    </div>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                        <?php if (count($receipts) > 8): ?><p class="small text-muted mt-2 mb-0">Showing the latest 8 of <?= count($receipts) ?> payments.</p><?php endif; ?>
                                    <?php else: ?>
                                        <p class="small text-muted mb-0"><i class="fas fa-wallet me-1"></i>No payments received yet. Payments recorded on this project's invoices show here.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if (trim((string)$model->description) !== ''): ?>
                    <div class="card rv-card mb-3">
                        <div class="card-header"><h2>Description</h2></div>
                        <div class="card-body small"><?= nl2br(Html::encode($model->description)) ?></div>
                    </div>
                    <?php endif; ?>

                    <?php if ($hasPhases): ?>
                    <div class="card border-0 shadow-sm mb-3">
                        <div class="card-header ui-section">Phases &amp; milestones</div>
                        <div class="table-responsive">
                            <table class="table list-table ui-table stack mb-0">
                                <thead class="table-light"><tr><th>Milestone</th><th class="text-end">Estimated</th><th class="text-end">Logged</th><th>Status</th></tr></thead>
                                <tbody>
                                <?php
                                $logged = [];
                                foreach ($phaseHours as $pr) { $logged[(int)$pr['phase_value'] . '-' . (int)$pr['milestone_value']] = (int)$pr['total_secs']; }
                                foreach ($phases as $ph): $ms = (int)$ph->milestone_status; ?>
                                    <tr>
                                        <td class="cell-title">Phase <?= (int)$ph->phase_value ?> · M<?= (int)$ph->milestone_value ?></td>
                                        <td class="text-end" data-label="Estimated"><?= $ph->milestone_hours ? $hm((int)$ph->milestone_hours) : '—' ?></td>
                                        <td class="text-end fw-semibold" data-label="Logged"><?= $hm($logged[(int)$ph->phase_value . '-' . (int)$ph->milestone_value] ?? 0) ?></td>
                                        <td data-label="Status"><span class="ui-pill tone-<?= Project::milestoneStatusTone($ms) ?>"><?= Html::encode(Project::milestoneStatusOptions()[$ms] ?? '—') ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- ── Attachments ─────────────────────────────────────── -->
                <div class="tab-pane fade" id="files" role="tabpanel" aria-labelledby="tab-files">
                    <div class="card rv-card">
                        <div class="card-header"><h2>Attachments</h2></div>
                        <div class="card-body">
                            <?php if ($canFiles): ?>
                                <div class="rv-drop" role="button" tabindex="0" aria-label="Upload files">
                                    <i class="fas fa-cloud-upload-alt" aria-hidden="true"></i>
                                    <strong class="d-block">Upload files</strong>
                                    <span class="js-drop-label small">Drop your files here or click to select (PDF, images, Office files, up to 20 MB)</span>
                                </div>
                                <input type="file" class="d-none js-file-input" multiple accept="<?= Html::encode(SafeUpload::acceptAttribute()) ?>">
                            <?php endif; ?>
                            <div class="rv-files">
                                <?php foreach ($attachments as $att):
                                    $ext  = strtolower((string)$att->type);
                                    $name = $att->getDisplayName();
                                    $url  = \backend\controllers\Controller::uploadUrl((string)$att->attachment_path);
                                    $icon = $ext === 'pdf' ? 'fa-file-pdf' : (in_array($ext, ['xls', 'xlsx', 'csv'], true) ? 'fa-file-excel' : (in_array($ext, ['doc', 'docx'], true) ? 'fa-file-word' : 'fa-file'));
                                ?>
                                    <div class="rv-file-wrap position-relative" data-file-id="<?= (int)$att->id ?>">
                                        <a class="rv-file" href="<?= Html::encode($url) ?>" target="_blank" rel="noopener" title="<?= Html::encode($name . ' · ' . $d($att->created_date)) ?>">
                                            <?php if ($att->isImage()): ?><img src="<?= Html::encode($url) ?>" alt="" loading="lazy">
                                            <?php else: ?><i class="fas <?= $icon ?> rv-file-ico<?= $ext === 'pdf' ? '' : ' is-doc' ?>"></i><?php endif; ?>
                                            <span><?= Html::encode($name) ?></span>
                                        </a>
                                        <?php if ($canFiles): ?>
                                            <button type="button" class="rv-file-del js-file-del" aria-label="Remove <?= Html::encode($name) ?>"><i class="fas fa-times"></i></button>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="rv-files-empty<?= $attachments ? ' d-none' : '' ?>"><i class="fas fa-paperclip me-1"></i>No files uploaded for this project yet.</div>
                        </div>
                    </div>
                </div>

                <!-- ── Hours & invoices ────────────────────────────────── -->
                <div class="tab-pane fade" id="hours" role="tabpanel" aria-labelledby="tab-hours">
                    <div class="card border-0 shadow-sm mb-3">
                        <div class="card-header ui-section flex-wrap">
                            <span>Hours by employee<?= $hasRange ? ' · ' . Html::encode(($fromDate ?: '…') . ' to ' . ($toDate ?: '…')) : '' ?></span>
                            <form method="get" action="<?= Url::to(['view', 'id' => $model->id]) ?>#hours" class="d-flex flex-wrap gap-2 align-items-center" style="text-transform:none;letter-spacing:0">
                                <input type="hidden" name="id" value="<?= (int)$model->id ?>">
                                <div style="width:140px"><?= DatePicker::widget([
                                    'name' => 'from_date', 'value' => $fromDate, 'type' => DatePicker::TYPE_INPUT,
                                    'options' => ['id' => 'filter-from-date', 'class' => 'form-control form-control-sm', 'placeholder' => 'From', 'aria-label' => 'From date', 'autocomplete' => 'off', 'data-range-from' => '#filter-to-date'],
                                    'pluginOptions' => ['format' => 'yyyy-mm-dd', 'autoclose' => true, 'todayHighlight' => true],
                                ]) ?></div>
                                <div style="width:140px"><?= DatePicker::widget([
                                    'name' => 'to_date', 'value' => $toDate, 'type' => DatePicker::TYPE_INPUT,
                                    'options' => ['id' => 'filter-to-date', 'class' => 'form-control form-control-sm', 'placeholder' => 'To', 'aria-label' => 'To date', 'autocomplete' => 'off', 'data-range-to' => '#filter-from-date'],
                                    'pluginOptions' => ['format' => 'yyyy-mm-dd', 'autoclose' => true, 'todayHighlight' => true],
                                ]) ?></div>
                                <button type="submit" class="btn btn-outline-primary btn-sm" aria-label="Apply date range"><i class="fas fa-filter"></i></button>
                                <?php if ($hasRange): ?>
                                    <?= Html::a('Clear', Url::to(['view', 'id' => $model->id]) . '#hours', ['class' => 'btn btn-outline-secondary btn-sm']) ?>
                                <?php endif; ?>
                            </form>
                        </div>
                        <?php Pjax::begin([
                            'id' => 'pjax-emp-hours', 'timeout' => 8000, 'enablePushState' => false,
                            'clientOptions' => ['scrollTo' => false], 'linkSelector' => '#pjax-emp-hours .pagination a', 'formSelector' => false,
                        ]); ?>
                        <?php
                        $rows   = $empHoursProvider->getModels();
                        $pg     = $empHoursProvider->getPagination();
                        $offset = $pg ? $pg->getOffset() : 0;
                        ?>
                        <div class="table-responsive">
                            <table class="table list-table ui-table stack mb-0">
                                <thead class="table-light">
                                <tr>
                                    <th style="width:40px">#</th>
                                    <th>Employee</th>
                                    <?php if ($hasPhases): ?><th>Milestone</th><?php endif; ?>
                                    <th class="text-end">Hours</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php if (!$rows): ?>
                                    <tr class="ui-empty-row"><td colspan="<?= $hasPhases ? 4 : 3 ?>" class="ui-empty-cell">
                                        <?= $this->render('@backend/views/_ui/_empty', ['icon' => 'user-clock', 'small' => true,
                                            'title' => 'No work logged' . ($hasRange ? ' in this range' : ' yet'),
                                            'text' => $hasRange ? 'Try a wider date range.' : 'Hours appear once work reports are filed.']) ?>
                                    </td></tr>
                                <?php endif; ?>
                                <?php foreach ($rows as $i => $row): ?>
                                    <tr>
                                        <td class="cell-num muted"><?= $offset + $i + 1 ?></td>
                                        <td class="cell-title"><?= Html::encode($row['developer_name'] ?: '—') ?></td>
                                        <?php if ($hasPhases): ?>
                                            <td data-label="Milestone">Phase <?= (int)$row['phase_value'] ?> · M<?= (int)$row['milestone_value'] ?></td>
                                        <?php endif; ?>
                                        <td class="text-end fw-semibold" data-label="Hours"><?= $hm((int)$row['total_secs']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                                <?php if ($empHoursProvider->getTotalCount() > 1): ?>
                                <tfoot><tr><td colspan="<?= $hasPhases ? 3 : 2 ?>" class="text-end">Total (all employees)</td><td class="text-end"><?= $hm($totalEmpSecsAll) ?></td></tr></tfoot>
                                <?php endif; ?>
                            </table>
                        </div>
                        <?php if ($pg && $pg->getPageCount() > 1): ?>
                        <div class="card-footer bg-white ui-pager">
                            <small class="text-muted">Showing <?= $offset + 1 ?>–<?= $offset + count($rows) ?> of <?= $empHoursProvider->getTotalCount() ?></small>
                            <?= LinkPager::widget([
                                'pagination' => $pg,
                                'options' => ['class' => 'pagination pagination-sm mb-0'],
                                'linkContainerOptions' => ['class' => 'page-item'],
                                'linkOptions' => ['class' => 'page-link'],
                                'disabledListItemSubTagOptions' => ['tag' => 'span', 'class' => 'page-link'],
                                'maxButtonCount' => 5,
                                'firstPageLabel' => '«', 'lastPageLabel' => '»', 'prevPageLabel' => '‹', 'nextPageLabel' => '›',
                            ]) ?>
                        </div>
                        <?php endif; ?>
                        <?php Pjax::end(); ?>
                    </div>

                    <div class="card border-0 shadow-sm">
                        <div class="card-header ui-section"><span>Invoices<?= $invoices ? ' (' . count($invoices) . ')' : '' ?></span></div>
                        <div class="table-responsive">
                            <table class="table list-table ui-table stack mb-0">
                                <thead class="table-light">
                                <tr><th style="width:40px">#</th><th>Invoice No</th><th>Date</th><th>Currency</th><th class="text-end">Received</th><th class="text-end">Pending</th></tr>
                                </thead>
                                <tbody>
                                <?php if (!$invoices): ?>
                                    <tr class="ui-empty-row"><td colspan="6" class="ui-empty-cell">
                                        <?= $this->render('@backend/views/_ui/_empty', ['icon' => 'file-invoice', 'title' => 'No invoices for this project', 'small' => true]) ?>
                                    </td></tr>
                                <?php endif; ?>
                                <?php foreach ($invoices as $i => $inv): ?>
                                    <tr>
                                        <td class="cell-num muted"><?= $i + 1 ?></td>
                                        <td class="cell-title"><?= Html::a(Html::encode($inv['invoice_no'] ?: 'INV-' . $inv['id']), ['/invoice/view', 'id' => $inv['id']], ['class' => 'text-reset text-decoration-none', 'target' => '_blank', 'rel' => 'noopener']) ?></td>
                                        <td class="small nowrap" data-label="Date"><?= $d($inv['invoice_date']) ?></td>
                                        <td class="small" data-label="Currency"><?= Html::encode($inv['currency'] ?: '—') ?></td>
                                        <td class="text-end nowrap text-success" data-label="Received"><?= number_format((float)$inv['paid_amount'], 2) ?></td>
                                        <td class="text-end nowrap <?= (float)$inv['pending_amount'] > 0 ? 'text-danger fw-semibold' : 'muted' ?>" data-label="Pending"><?= number_format((float)$inv['pending_amount'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                                <?php if (count($invoices) > 1): ?>
                                <tfoot><tr><td colspan="4" class="text-end">Total</td><td class="text-end"><?= number_format($totalPaid, 2) ?></td><td class="text-end"><?= number_format($totalPend, 2) ?></td></tr></tfoot>
                                <?php endif; ?>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if (($isCompleted && !$activeAmc && $canStartAmc) || $canStatus): ?>
    <div class="d-none" aria-hidden="true">
        <?= DatePicker::widget(['name' => '_live_date_assets', 'type' => DatePicker::TYPE_INPUT, 'pluginOptions' => ['format' => 'yyyy-mm-dd']]) ?>
    </div>
    <?php endif; ?>
</div>
