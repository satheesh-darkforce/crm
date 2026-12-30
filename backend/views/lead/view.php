<?php
/**
 * Lead workspace — layout from the old Green Divine admin panel:
 * stage bar, then Client details | Notes | Team + quote + attachments,
 * then the Smart view and the follow-ups.
 *
 * @var \yii\web\View $this
 * @var \backend\models\Lead $lead
 * @var \backend\models\LeadFollowers[] $followers
 * @var int $openFollowUps
 * @var \backend\models\LeadAttachments[] $attachments
 * @var array $insight  score, band, actions, duplicates, estimate (LeadInsight)
 * @var bool $assignedView  opened from Assigned Leads: follow-up status is read-only
 * @var array $notes  RecordNote::toClient() rows, newest first
 * @var array $users  user_id => name (assignable people)
 */

use backend\assets\RecordViewAsset;
use backend\components\LeadAccess;
use backend\controllers\Controller;
use backend\models\Lead;
use backend\models\LeadFollowers;
use backend\models\RecordNote;
use common\components\UserAccess;
use yii\bootstrap5\Html;
use yii\helpers\Json;
use yii\helpers\Url;

RecordViewAsset::register($this);
$this->title = 'View Lead';

$ls               = (int)$lead->lead_status;
$isClosed         = in_array($ls, [Lead::LEAD_STATUS_CONVERTED, Lead::LEAD_STATUS_DROPPED], true);
$canEdit          = !$isClosed && UserAccess::checkAccess('lead/update');
$canStage         = UserAccess::checkAccess('lead/change-stage');
$canCloseFollowUp = !$assignedView && UserAccess::checkAccess('lead/change-followup-status');
$canAttachments   = UserAccess::checkAccess('lead-followers/view-attachments');
$canAddFollowUp   = !$isClosed && UserAccess::checkAccess('lead-followers/create');
$canUpload        = UserAccess::checkAccess('lead/upload-attachment');
$canQuote         = $ls !== Lead::LEAD_STATUS_DROPPED && UserAccess::checkAccess('lead/create-quotation');
$backUrl          = $assignedView ? ['assigned'] : (Yii::$app->request->referrer ?: ['index']);
$simple           = \backend\components\Crm::simple();

$stageNow = $lead->stageKey();
$targets  = $canStage ? Lead::stageTargets($stageNow, LeadAccess::canReopen()) : [];
$quotes   = $lead->quotations;
$dial     = $lead->getDialNumber();

/** Click-to-edit value (or plain text when the lead cannot be edited). */
$field = function (string $attr, string $label, string $kind = 'text') use ($lead, $canEdit): string {
    $raw   = (string)($lead->$attr ?? '');
    $empty = trim($raw) === '';
    $text  = Html::tag('span', $empty ? '—' : Html::encode($raw), ['class' => 'rv-text']);
    if (!$canEdit) {
        return Html::tag('span', $text, ['class' => 'rv-v' . ($empty ? ' is-empty' : '')]);
    }
    return Html::tag('button', $text . '<i class="fas fa-pen" aria-hidden="true"></i>', [
        'type' => 'button', 'class' => 'rv-v rv-edit' . ($empty ? ' is-empty' : ''),
        'data' => ['field' => $attr, 'kind' => $kind, 'value' => $raw, 'label' => $label],
        'aria-label' => 'Edit ' . $label,
    ]);
};
/** Team card value: a person or the site visit date, editable from the card. */
$team = function (string $attr, string $label, string $display, string $value, string $kind, bool $required = false) use ($canEdit): string {
    $empty = $display === '' || $display === '-';
    $text  = Html::tag('span', $empty ? '—' : Html::encode($display), ['class' => 'rv-text']);
    if (!$canEdit) {
        return Html::tag('span', $text, ['class' => 'rv-v' . ($empty ? ' is-empty' : '')]);
    }
    return Html::tag('button', $text . '<i class="fas fa-pen" aria-hidden="true"></i>', [
        'type' => 'button', 'class' => 'rv-v rv-edit' . ($empty ? ' is-empty' : ''),
        'data' => ['assign' => $attr, 'kind' => $kind, 'value' => $value, 'label' => $label, 'required' => $required ? 1 : 0],
        'aria-label' => 'Change ' . $label,
    ]);
};
$plain = fn($v) => ($v === null || trim((string)$v) === '' || $v === '-')
    ? '<span class="rv-v is-empty">—</span>'
    : '<span class="rv-v">' . Html::encode($v) . '</span>';

$urls = [
    'addNote'    => Url::to(['/lead/add-note']),
    'updateNote' => Url::to(['/lead/update-note']),
    'field'      => Url::to(['/lead/update-field']),
    'assign'     => Url::to(['/lead/assign']),
    'stage'      => Url::to(['/lead/change-stage']),
] + ($canUpload ? ['upload' => Url::to(['/lead/upload-attachment'])] : [])
  + ($canEdit && UserAccess::checkAccess('lead/delete-attachment') ? ['deleteFile' => Url::to(['/lead/delete-attachment']), 'deleteParam' => 'id'] : []);

$followState = $isClosed ? '' : Lead::followUpState($lead->meeting_reported_date);
?>
<div class="ui-page rv-page lead-view" data-id="<?= (int)$lead->id ?>"
     data-urls="<?= Html::encode(Json::encode($urls)) ?>"
     data-notes="<?= Html::encode(Json::encode($notes)) ?>"
     data-users="<?= Html::encode(Json::encode($canEdit ? (object)$users : new stdClass())) ?>">

    <div class="ui-head">
        <div>
            <h1><?= Html::encode($lead->client_name ?: 'Lead #' . $lead->id) ?></h1>
            <div class="ui-sub">
                Lead #<?= (int)$lead->id ?>
                <?php if ($lead->company_name): ?> · <?= Html::encode($lead->company_name) ?><?php endif; ?>
                <?php if ($lead->title): ?> · <?= Html::encode($lead->title) ?><?php endif; ?>
            </div>
        </div>
        <div class="ui-actions">
            <button type="button" class="btn btn-outline-primary btn-sm" data-ui-modal="#lead-timeline-modal"
                    data-url="<?= Url::to(['/lead/timeline', 'id' => $lead->id]) ?>"><i class="fas fa-stream me-1"></i>Timeline</button>
            <?php if ($dial): ?>
                <?= Html::a('<i class="fas fa-phone me-1"></i>Call', 'tel:+' . $dial, ['class' => 'btn btn-success btn-sm', 'encode' => false]) ?>
                <?php if (UserAccess::checkAccess('whatsapp/chat')): ?>
                    <?= Html::a('<i class="fab fa-whatsapp me-1"></i>WhatsApp', 'https://wa.me/' . $dial, [
                        'class' => 'btn btn-outline-success btn-sm js-wa-open', 'encode' => false,
                        'data-url' => Url::to(['/whatsapp/chat', 'lead' => $lead->id]),
                    ]) ?>
                <?php else: ?>
                    <?= Html::a('<i class="fab fa-whatsapp me-1"></i>WhatsApp', 'https://wa.me/' . $dial, ['class' => 'btn btn-outline-success btn-sm', 'encode' => false, 'target' => '_blank', 'rel' => 'noopener']) ?>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($canEdit): ?>
                <?= Html::a('<i class="fas fa-pen me-1"></i>Edit', ['update', 'id' => $lead->id], ['class' => 'btn btn-outline-primary btn-sm', 'encode' => false]) ?>
            <?php endif; ?>
            <?php if ($ls === Lead::LEAD_STATUS_CONVERTED && (int)$lead->is_client === 0 && UserAccess::checkAccess('lead/add-to-client')): ?>
                <?= Html::a('<i class="fas fa-user-plus me-1"></i>Add To Client', ['add-to-client', 'id' => $lead->id], ['class' => 'btn btn-primary btn-sm', 'encode' => false]) ?>
            <?php endif; ?>
            <?php if ($canQuote): ?>
                <?= Html::a('<i class="fas fa-file-signature me-1"></i>' . ($quotes ? 'New quotation' : 'Create quotation'), ['create-quotation', 'id' => $lead->id], ['class' => 'btn btn-primary btn-sm', 'encode' => false,
                    'title' => $lead->client_id ? 'Quote this lead (client already linked)' : 'Creates the client from this lead and opens a quotation with suggested items',
                    'data' => ['method' => 'post']]) ?>
            <?php endif; ?>
            <?= Html::a('<i class="fas fa-arrow-left me-1"></i>Back', $backUrl, ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
        </div>
    </div>

    <!-- Stage bar -->
    <div class="rv-bar">
        <div class="rv-bar-meta">
            <span><i class="far fa-calendar me-1"></i>Created <strong><?= Html::encode($lead->created_date ? date('d M Y', strtotime($lead->created_date)) : '—') ?></strong></span>
            <span>by <strong><?= Html::encode(Lead::userLabel($lead->createdBy)) ?></strong></span>
            <span>Source <strong><?= Html::encode($lead->getSourceLabel() ?: '—') ?></strong></span>
        </div>
        <div class="rv-stages" role="group" aria-label="Lead stage">
            <?php foreach (Lead::stageLabels() as $key => $label): ?>
                <?php $active = $key === $stageNow; ?>
                <button type="button" class="rv-stage<?= $active ? ' is-active' : '' ?>" data-stage="<?= $key ?>" data-tone="<?= $key ?>"
                        aria-pressed="<?= $active ? 'true' : 'false' ?>"
                        <?= !$active && !in_array($key, $targets, true) ? 'disabled' : '' ?>><?= Html::encode($key === Lead::STAGE_CONVERTED ? 'Converted' : $label) ?></button>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($ls === Lead::LEAD_STATUS_DROPPED && $lead->reason): ?>
        <div class="alert alert-danger py-2 small"><i class="fas fa-ban me-1"></i><strong>Dropped<?= $lead->dropped_date_time ? ' on ' . Html::encode(date('d M Y', strtotime($lead->dropped_date_time))) : '' ?>:</strong> <?= Html::encode($lead->reason) ?></div>
    <?php elseif ($ls === Lead::LEAD_STATUS_CONVERTED): ?>
        <div class="alert alert-success py-2 small"><i class="fas fa-trophy me-1"></i><strong>Converted<?= $lead->converted_date_time ? ' on ' . Html::encode(date('d M Y', strtotime($lead->converted_date_time))) : '' ?>.</strong> Converted leads are read-only; notes can still be added.</div>
    <?php endif; ?>

    <?php
    // Linked records: client, quotations and their invoices.
    $linked = [];
    if ($lead->client_id && ($cl = $lead->client) && UserAccess::checkAccess('client/view')) {
        $linked[] = ['icon' => 'user', 'label' => 'Client', 'text' => $cl->client_name, 'url' => ['/client/view', 'id' => $cl->id], 'tone' => 'accent'];
    }
    foreach ($quotes as $lq) {
        [$qp, $qt] = $lq->getQuoteStatusPill();
        $linked[] = ['icon' => 'file-signature', 'label' => 'Quotation', 'text' => $lq->quote_no, 'sub' => $qp . ' · ₹' . number_format((float) ($lq->grand_total ?: $lq->estimation_cost), 0), 'url' => ['/client-quotation/view', 'id' => $lq->id], 'tone' => $qt];
        foreach ($lq->invoices as $li) {
            $linked[] = ['icon' => 'receipt', 'label' => 'Invoice', 'text' => $li->invoice_no ?: 'Draft', 'sub' => (int) $li->payment_status === 2 ? 'Paid' : ((int) $li->payment_status === 1 ? 'Part paid' : 'Unpaid'), 'url' => ['/invoice/view', 'id' => $li->id], 'tone' => (int) $li->payment_status === 2 ? 'success' : 'warning'];
        }
    }
    ?>
    <?= $this->render('@backend/views/_ui/_linked', ['items' => $linked, 'title' => 'Sales journey']) ?>

    <div class="row g-3 mb-3">
        <!-- Client details -->
        <div class="col-xl-3 col-lg-6">
            <div class="card rv-card h-100">
                <div class="card-header"><h2>Client details</h2>
                    <?php if ($canEdit): ?><span class="small text-muted">Click a value to edit</span><?php endif; ?>
                </div>
                <div class="card-body">
                    <ul class="rv-info">
                        <li><span class="rv-k">Client name</span><?= $field('client_name', 'Client name') ?></li>
                        <li><span class="rv-k">Contact</span><?= $field('contact_no', 'Contact no', 'tel') ?></li>
                        <li><span class="rv-k">Contact 2</span><?= $field('contact_no2', 'Contact no 2', 'tel') ?></li>
                        <li><span class="rv-k">Email</span><?= $field('email', 'Email', 'email') ?></li>
                        <li><span class="rv-k">Company</span><?= $field('company_name', 'Company') ?></li>
                        <li class="m-green"><span class="rv-k">City</span><?= $field('country', 'City') ?></li>
                        <li class="m-green"><span class="rv-k">Address</span><?= $field('address', 'Address', 'textarea') ?></li>
                        <li class="m-amber"><span class="rv-k">Lead source</span><?= $plain($lead->getSourceLabel() . ($lead->source_detail ? ' — ' . $lead->source_detail : '')) ?></li>
                        <li><span class="rv-k">Project title</span><?= $field('title', 'Project title') ?></li>
                        <li><span class="rv-k">Interested in</span><?= $plain($lead->interests ? implode(', ', array_map(fn($c) => $c->name, $lead->interests)) : '') ?></li>
                        <li><span class="rv-k">Size</span><?= $plain($lead->getAreaLabel()) ?></li>
                        <li><span class="rv-k">Installation wanted by</span><?= $plain($lead->expected_install_date ? date('d M Y', strtotime($lead->expected_install_date)) : '') ?></li>
                        <li class="m-teal"><span class="rv-k">Estimated value</span><?= $plain((float)$lead->lead_value > 0 ? '₹' . number_format((float)$lead->lead_value, 0) : '') ?></li>
                        <?php if (!$simple): ?>
                            <li class="m-teal"><span class="rv-k">Expected budget</span><?= $plain((float)$lead->expected_budget > 0 ? '₹' . number_format((float)$lead->expected_budget, 0) : '') ?></li>
                            <li><span class="rv-k">Contact person</span><?= $plain(implode(' · ', array_filter([$lead->contact_person_name, $lead->contact_person_mobile, $lead->contact_person_email]))) ?></li>
                            <li><span class="rv-k">Mode / stage</span><?= $plain(implode(' · ', array_filter([$lead->getModeLabel(), $lead->getStageLabel()]))) ?></li>
                        <?php endif; ?>
                    </ul>
                    <?php if (trim((string)$lead->description) !== ''): ?>
                        <div class="mt-2 pt-2 border-top small">
                            <div class="text-muted mb-1" style="font-size:.72rem">Requirement</div>
                            <?= Lead::renderRichText($lead->description) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Notes -->
        <div class="col-xl-6 col-lg-12 order-xl-0 order-lg-last">
            <div class="card rv-card h-100">
                <div class="card-header"><h2>Notes <span class="text-muted fw-normal js-notes-count"></span></h2></div>
                <div class="card-body">
                    <div class="rv-quick" role="group" aria-label="Quick notes">
                        <?php foreach (RecordNote::LEAD_QUICK as $label => $text): ?>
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

        <!-- Team, quote, attachments -->
        <div class="col-xl-3 col-lg-6">
            <div class="card rv-card">
                <div class="card-header"><h2>Lead assigned to</h2></div>
                <div class="card-body">
                    <ul class="rv-team">
                        <li class="t-blue"><span class="rv-k">Sales</span>
                            <?= $team('assigned_to', 'Sales person', Lead::userLabel($lead->assignedTo), (string)$lead->assigned_to, 'user', true) ?></li>
                        <li class="t-amber"><span class="rv-k">Quotation</span>
                            <?= $team('quotation_by', 'Quotation by', $lead->quotation_by ? Lead::userLabel($lead->quotationBy) : '', (string)$lead->quotation_by, 'user') ?></li>
                        <li class="t-teal"><span class="rv-k">Site visit / meeting</span>
                            <?= $team('site_visit_by', 'Site visit by', $lead->site_visit_by ? Lead::userLabel($lead->siteVisitBy) : '', (string)$lead->site_visit_by, 'user') ?></li>
                        <li class="t-green<?= $followState === 'overdue' ? ' is-overdue' : '' ?>"><span class="rv-k">Next follow-up<?= $followState === 'overdue' ? ' · overdue' : ($followState === 'today' ? ' · today' : '') ?></span>
                            <?php $fu = $lead->meeting_reported_date ? Lead::formatDateTime($lead->meeting_reported_date) : ''; ?>
                            <?php if ($canAddFollowUp): ?>
                                <?= Html::a(Html::encode($fu ?: 'Schedule a follow-up'), ['/lead-followers/create', 'id' => $lead->id], ['class' => 'rv-v', 'title' => 'Add the next follow-up']) ?>
                            <?php else: ?>
                                <?= $plain($fu) ?>
                            <?php endif; ?></li>
                        <li class="t-navy"><span class="rv-k">Site visit date</span>
                            <?= $team('site_visit_date', 'Site visit date', $lead->site_visit_date ? Lead::formatDateTime($lead->site_visit_date) : '',
                                $lead->site_visit_date ? date('Y-m-d\TH:i', strtotime($lead->site_visit_date)) : '', 'datetime') ?></li>
                    </ul>
                </div>
            </div>

            <div class="card rv-card">
                <div class="card-header"><h2>Quote shared?</h2>
                    <span class="ui-pill tone-<?= $quotes ? 'success' : 'neutral' ?>"><?= $quotes ? 'Yes' : 'Not yet' ?></span>
                </div>
                <div class="card-body pt-1">
                    <?php if ($quotes): ?>
                        <ul class="rv-facts">
                            <?php foreach (array_slice($quotes, 0, 3) as $q): [$qp] = $q->getQuoteStatusPill(); ?>
                                <li><span><?= UserAccess::checkAccess('client-quotation/view') ? Html::a(Html::encode($q->quote_no), ['/client-quotation/view', 'id' => $q->id]) : Html::encode($q->quote_no) ?> · <?= Html::encode($qp) ?></span>
                                    <strong>₹<?= number_format((float)($q->grand_total ?: $q->estimation_cost), 0) ?></strong></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="small text-muted mb-2">No quotation has been made for this lead yet.</p>
                        <?php if ($canQuote): ?>
                            <?= Html::a('<i class="fas fa-file-signature me-1"></i>Create quotation', ['create-quotation', 'id' => $lead->id], ['class' => 'btn btn-outline-primary btn-sm', 'encode' => false, 'data' => ['method' => 'post']]) ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card rv-card">
                <div class="card-header"><h2><i class="fas fa-paperclip me-1"></i>Attachments <span class="text-muted fw-normal js-files-count"><?= $attachments ? '(' . count($attachments) . ')' : '' ?></span></h2></div>
                <div class="card-body">
                    <?php if ($canUpload): ?>
                        <div class="rv-drop" role="button" tabindex="0" aria-label="Upload files">
                            <i class="fas fa-cloud-upload-alt" aria-hidden="true"></i>
                            <span class="js-drop-label small">Drop files here or click to upload</span>
                        </div>
                        <input type="file" class="d-none js-file-input" multiple accept="<?= Html::encode(\backend\components\LeadFiles::acceptAttribute()) ?>">
                    <?php endif; ?>
                    <div class="rv-files">
                        <?php foreach ($attachments as $att):
                            $ext  = strtolower((string)$att->type ?: pathinfo((string)$att->attachment_path, PATHINFO_EXTENSION));
                            $name = basename((string)$att->attachment_path);
                            $url  = Controller::uploadUrl((string)$att->attachment_path);
                            $img  = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
                            $icon = $ext === 'pdf' ? 'fa-file-pdf' : (in_array($ext, ['xls', 'xlsx', 'csv'], true) ? 'fa-file-excel' : (in_array($ext, ['doc', 'docx'], true) ? 'fa-file-word' : 'fa-file'));
                        ?>
                            <div class="rv-file-wrap position-relative" data-file-id="<?= (int)$att->id ?>">
                                <a class="rv-file" href="<?= Html::encode($url) ?>" target="_blank" rel="noopener" title="<?= Html::encode($name) ?>">
                                    <?php if ($img): ?><img src="<?= Html::encode($url) ?>" alt="" loading="lazy">
                                    <?php else: ?><i class="fas <?= $icon ?> rv-file-ico<?= $ext === 'pdf' ? '' : ' is-doc' ?>"></i><?php endif; ?>
                                    <span><?= Html::encode($name) ?></span>
                                </a>
                                <?php if (isset($urls['deleteFile'])): ?>
                                    <button type="button" class="rv-file-del js-file-del" aria-label="Remove <?= Html::encode($name) ?>"><i class="fas fa-times"></i></button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="rv-files-empty<?= $attachments ? ' d-none' : '' ?>"><i class="fas fa-paperclip me-1"></i>No attachments.</div>
                </div>
            </div>
        </div>
    </div>

    <?= $this->render('_insight', ['lead' => $lead, 'insight' => $insight]) ?>

    <div class="card border-0 shadow-sm">
        <div class="card-header ui-section">
            <span>Follow Ups<?= $followers ? ' (' . count($followers) . ')' : '' ?></span>
            <?php if ($canAddFollowUp): ?>
                <?= Html::a('<i class="fas fa-plus me-1"></i>Add Follow Up', ['/lead-followers/create', 'id' => $lead->id], ['class' => 'btn btn-primary btn-sm', 'encode' => false]) ?>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="table list-table ui-table stack mb-0">
                <thead class="table-light">
                <tr>
                    <th style="width:40px">#</th>
                    <th>Subject</th>
                    <th>Follow Up</th>
                    <th>Description</th>
                    <th>Created By</th>
                    <th>Assigned To</th>
                    <th>Mode</th>
                    <th>Status</th>
                    <th class="text-end" style="width:56px"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$followers): ?>
                    <tr class="ui-empty-row"><td colspan="9" class="ui-empty-cell">
                        <?= $this->render('@backend/views/_ui/_empty', [
                            'icon' => 'calendar-check', 'title' => 'No follow-ups yet', 'small' => true,
                            'text' => $canAddFollowUp ? 'Schedule the next conversation with this lead.' : null,
                        ]) ?>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($followers as $i => $f): ?>
                    <?php
                    $open  = (int)$f->followup_status === LeadFollowers::FOLLOWUP_OPEN;
                    $state = $open && !$isClosed ? Lead::followUpState($f->follow_up_date) : '';
                    ?>
                    <tr class="<?= $state ? 'fu-' . $state : '' ?>">
                        <td class="cell-num muted"><?= $i + 1 ?></td>
                        <td class="cell-title wrap"><?= Html::encode($f->subject ?: '-') ?></td>
                        <td class="small" data-label="Follow Up"><?= $this->render('_due', ['label' => $f->getScheduledLabel(), 'state' => $state]) ?></td>
                        <td class="wrap small" data-label="Description"><?= trim((string)$f->description) !== '' ? Lead::renderRichText($f->description) : '-' ?></td>
                        <td class="small" data-label="Created By"><?= Html::encode(Lead::userLabel($f->createdBy)) ?></td>
                        <td class="small" data-label="Assigned To"><?= Html::encode(Lead::userLabel($f->assignedTo)) ?></td>
                        <td class="small" data-label="Mode"><?= Html::encode(Lead::modeLabel($f->mode) . ((int)$f->mode === Lead::MODE_OTHER && $f->other_mode ? ' — ' . $f->other_mode : '')) ?></td>
                        <td data-label="Status">
                            <span class="ui-pill tone-<?= $open ? 'accent' : 'neutral' ?>"><?= Html::encode($f->getFollowupStatusLabel()) ?></span>
                        </td>
                        <td class="cell-actions text-end">
                            <div class="dropdown">
                                <button class="btn btn-outline-secondary act-btn dropdown-toggle" type="button"
                                        data-bs-toggle="dropdown" aria-expanded="false" aria-label="Follow-up actions">&#8942;</button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="min-width:190px">
                                    <?php if (UserAccess::checkAccess('lead-followers/view')): ?>
                                        <li><?= Html::a('<i class="fas fa-eye me-2"></i>View', ['/lead-followers/view', 'id' => $f->id], ['class' => 'dropdown-item', 'encode' => false]) ?></li>
                                    <?php endif; ?>
                                    <?php if ($canAttachments): ?>
                                        <li><a href="#" class="dropdown-item" data-ui-modal="#followup-attachments-modal"
                                               data-url="<?= Url::to(['/lead-followers/view-attachments', 'id' => $f->id]) ?>">
                                            <i class="fas fa-paperclip me-2"></i>Attachments</a></li>
                                    <?php endif; ?>
                                    <?php if (!$isClosed && UserAccess::checkAccess('lead-followers/update')): ?>
                                        <li><?= Html::a('<i class="fas fa-pen me-2"></i>Edit', ['/lead-followers/update', 'id' => $f->id], ['class' => 'dropdown-item', 'encode' => false]) ?></li>
                                    <?php endif; ?>
                                    <?php if ($open && !$isClosed && $canCloseFollowUp): ?>
                                        <li><a href="#" class="dropdown-item js-close-followup" data-id="<?= $f->id ?>" data-lead="<?= $lead->id ?>"
                                               data-only-open="<?= $openFollowUps <= 1 ? 1 : 0 ?>"><i class="fas fa-check me-2"></i>Close Follow-up</a></li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="lead-timeline-modal" tabindex="-1" aria-labelledby="lead-timeline-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title" id="lead-timeline-title"><i class="fas fa-stream me-1"></i>Timeline · <?= Html::encode($lead->client_name ?: 'Lead #' . $lead->id) ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body"></div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="followup-attachments-modal" tabindex="-1" aria-labelledby="followup-attachments-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title" id="followup-attachments-title">Follow-up attachments</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body"></div>
            </div>
        </div>
    </div>
</div>

<?php if (UserAccess::checkAccess('whatsapp/chat')): ?><?= $this->render('@backend/views/whatsapp/_drawer') ?><?php endif; ?>
