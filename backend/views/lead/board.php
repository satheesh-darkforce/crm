<?php
/**
 * Kanban boards for leads (Zoho-style stage view), in two modes:
 *  - lead:    New Lead → Cold → Warm → Hot → Project Converted / Dropped  (lead/change-stage)
 *  - project: Project Confirmation → … → Project Closed for converted leads (lead/change-project-stage)
 * Cards are titled by the project; dragging a card (or ⋮ → Move to) changes its stage (leads.js).
 *
 * @var \yii\web\View $this
 * @var string $mode         lead | project
 * @var string $list         index | my-leads | assigned | projects
 * @var string $title
 * @var array  $columns      key => [label, count, value, leads[]]
 * @var array  $transitions  key => [keys a card in that column may move to]
 * @var array  $filters
 * @var array  $users        user_id => username
 */

use backend\models\Lead;
use common\components\UserAccess;
use yii\bootstrap5\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$this->title = $title;
$isProject = $mode === 'project';

$canMove    = UserAccess::checkAccess($isProject ? 'lead/change-project-stage' : 'lead/change-stage');
$canCreate  = UserAccess::checkAccess('lead/create');
$canQuickFu = UserAccess::checkAccess('lead-followers/create');
$canView    = UserAccess::checkAccess('lead/view');
$canEdit    = UserAccess::checkAccess('lead/update');
$canWhatsApp = UserAccess::checkAccess('whatsapp/chat');

$closedKeys = $isProject ? [] : [Lead::STAGE_CONVERTED, Lead::STAGE_DROPPED];
$sumCount = 0;
$sumValue = 0.0;
foreach ($columns as $key => $col) {
    if (!in_array($key, $closedKeys, true)) { $sumCount += $col['count']; $sumValue += $col['value']; }
}
if (!$canMove) {
    $transitions = array_map(fn() => [], $transitions);
}

/** ₹ with Indian digit grouping (2,95,000). */
$inr = static function (float $v): string {
    $n = (string)(int)round($v);
    if (strlen($n) > 3) {
        $n = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($n, 0, -3)) . ',' . substr($n, -3);
    }
    return '₹ ' . $n;
};

$filterKeys = ['q', 'assigned_to', 'lead_source', 'due'];
$active     = count(array_filter(array_intersect_key($filters, array_flip($filterKeys)), fn($v) => $v !== ''));
$dueOptions = ['' => 'Any time', 'overdue' => 'Overdue', 'today' => 'Today', 'week' => 'Next 7 days', 'none' => 'No follow-up date'];
$dueLabels  = ['overdue' => 'Overdue', 'today' => 'Today', 'tomorrow' => 'Tomorrow'];
$route      = $isProject ? 'projects' : 'board';
?>
<div class="ui-page lead-board">
    <div class="ui-head">
        <div>
            <h1><?= Html::encode($title) ?></h1>
            <div class="ui-sub">
                <?= number_format($sumCount) ?> <?= $isProject ? 'project' : 'open lead' ?><?= $sumCount === 1 ? '' : 's' ?>
                · <?= $inr($sumValue) ?><?= $isProject ? ' total value' : ' in pipeline' ?><?= $active ? ' · filtered' : '' ?>
            </div>
        </div>
        <div class="ui-actions">
            <?php if (!$isProject): ?>
                <?= $this->render('_view_toggle', ['active' => 'board', 'list' => $list]) ?>
            <?php else: ?>
                <?= Html::a('<i class="fas fa-list me-1"></i>Converted list', ['converted'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
            <?php endif; ?>
            <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#lb-filters"
                    aria-expanded="false" aria-controls="lb-filters">
                <i class="fas fa-filter me-1"></i>Filter<?php if ($active): ?> <span class="ui-count ms-1"><?= $active ?></span><?php endif; ?>
            </button>
            <?php if ($canCreate && !$isProject): ?>
                <?= Html::a('<i class="fas fa-plus me-1"></i>Add Lead', ['create'], ['class' => 'btn btn-primary btn-sm', 'encode' => false]) ?>
            <?php endif; ?>
        </div>
    </div>

    <?= $this->render('_tabs', ['active' => $list]) ?>

    <div class="lb-wrap">
        <!-- Filter panel -->
        <aside class="lb-filters collapse d-lg-block" id="lb-filters" aria-label="Filter">
            <form method="get" action="<?= Url::to([$route]) ?>">
                <?php if (!$isProject): ?><input type="hidden" name="list" value="<?= Html::encode($list) ?>"><?php endif; ?>
                <div class="lb-filters-title">Filter <?= $isProject ? 'Projects' : 'Leads' ?> by</div>
                <div class="lb-search">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input type="search" name="q" value="<?= Html::encode($filters['q']) ?>" maxlength="100"
                           class="form-control form-control-sm" placeholder="Client or project" aria-label="Search by client or project name">
                </div>

                <?php if (!$isProject): ?>
                <fieldset class="lb-group">
                    <legend>Next follow-up</legend>
                    <?php foreach ($dueOptions as $val => $label): ?>
                        <label class="lb-opt">
                            <input type="radio" name="due" value="<?= $val ?>" <?= (string)$filters['due'] === (string)$val ? 'checked' : '' ?>>
                            <span><?= $label ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <?php endif; ?>

                <div class="lb-group">
                    <label class="lb-legend" for="lb-assigned">Assigned to</label>
                    <?= Html::dropDownList('assigned_to', $filters['assigned_to'], $users, ['id' => 'lb-assigned', 'class' => 'form-select form-select-sm', 'prompt' => 'Anyone']) ?>
                </div>
                <div class="lb-group">
                    <label class="lb-legend" for="lb-source">Source</label>
                    <?= Html::dropDownList('lead_source', $filters['lead_source'], Lead::sourceOptions(), ['id' => 'lb-source', 'class' => 'form-select form-select-sm', 'prompt' => 'All sources']) ?>
                </div>

                <div class="d-flex gap-2 mt-3">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Apply</button>
                    <?= Html::a('Reset', $isProject ? [$route] : [$route, 'list' => $list], ['class' => 'btn btn-outline-secondary btn-sm flex-fill']) ?>
                </div>
            </form>
        </aside>

        <!-- Board -->
        <div class="lb-board" id="lead-board" data-mode="<?= $mode ?>"
             data-move-url="<?= Url::to([$isProject ? 'change-project-stage' : 'change-stage']) ?>"
             data-transitions="<?= Html::encode(Json::encode((object)$transitions)) ?>">
            <?php foreach ($columns as $key => $col):
                $key = (string)$key;
                $isClosedCol = in_array($key, $closedKeys, true); ?>
                <section class="lb-col stage-<?= $isProject ? 'p' . $key : $key ?>" data-stage="<?= $key ?>" aria-label="<?= Html::encode($col['label']) ?>">
                    <header class="lb-col-head" data-count="<?= $col['count'] ?>" data-value="<?= $col['value'] ?>">
                        <div class="lb-col-title">
                            <span class="js-col-label"><?= Html::encode($col['label']) ?></span>
                            <span class="lb-badge js-col-count"><?= $col['count'] ?></span>
                        </div>
                        <div class="lb-col-value js-col-value"><?= $inr($col['value']) ?></div>
                        <?php if ($isClosedCol): ?><div class="lb-col-note">Last 30 days</div><?php endif; ?>
                    </header>
                    <div class="lb-col-body">
                        <div class="lb-empty<?= $col['leads'] ? ' d-none' : '' ?>">No <?= $isProject ? 'projects' : 'leads' ?> found.</div>
                        <?php foreach ($col['leads'] as $lead): /** @var Lead $lead */
                            $next    = $transitions[$key] ?? [];
                            $state   = ($isProject || $isClosedCol) ? '' : Lead::followUpState($lead->meeting_reported_date);
                            $value   = (float)$lead->lead_value;
                            $project = $lead->getProjectLabel();
                            $client  = trim((string)$lead->client_name) ?: $project;   // cards are named by the client
                            ?>
                            <article class="lb-card<?= $state ? ' fu-' . $state : '' ?>" data-id="<?= $lead->id ?>" data-stage="<?= $key ?>"
                                     data-value="<?= $value ?>" data-name="<?= Html::encode($client) ?>" <?= $next ? 'draggable="true"' : '' ?>>
                                <div class="lb-card-top">
                                    <div class="lb-card-name" title="<?= Html::encode($client . ($project !== $client ? ' — ' . $project : '')) ?>">
                                        <i class="fas fa-user-tie me-1 lb-proj-icon" aria-hidden="true"></i>
                                        <?= $canView ? Html::a(Html::encode($client), ['view', 'id' => $lead->id]) : Html::encode($client) ?>
                                    </div>
                                    <div class="dropdown ms-auto">
                                        <button class="lb-card-menu" type="button" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}'
                                                aria-expanded="false" aria-label="Actions for <?= Html::encode($client) ?>">&#8942;</button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                            <?php if ($canView): ?>
                                                <li><?= Html::a('<i class="fas fa-eye me-2"></i>View', ['view', 'id' => $lead->id], ['class' => 'dropdown-item', 'encode' => false]) ?></li>
                                            <?php endif; ?>
                                            <?php if ($canWhatsApp && $lead->contact_no): ?>
                                                <li><a href="#" class="dropdown-item js-wa-open" data-url="<?= Url::to(['/whatsapp/chat', 'lead' => $lead->id]) ?>">
                                                    <i class="fab fa-whatsapp me-2 text-success"></i>WhatsApp</a></li>
                                            <?php endif; ?>
                                            <?php if ($canEdit && !$isClosedCol && !$isProject): ?>
                                                <li class="js-open-only"><?= Html::a('<i class="fas fa-pen me-2"></i>Edit', ['update', 'id' => $lead->id], ['class' => 'dropdown-item', 'encode' => false]) ?></li>
                                            <?php endif; ?>
                                            <?php if ($canQuickFu && !$isClosedCol && !$isProject): ?>
                                                <li class="js-open-only"><a href="#" class="dropdown-item" data-ui-modal="#fu-quick-modal" data-url="<?= Url::to(['/lead-followers/create', 'id' => $lead->id]) ?>">
                                                    <i class="fas fa-phone-alt me-2"></i>Log follow-up</a></li>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                </div>
                                <?php if ($lead->contact_no): ?>
                                    <div class="lb-line muted"><i class="fas fa-phone fa-fw me-1"></i><?= Html::encode($lead->contact_no) ?></div>
                                <?php endif; ?>
                                <div class="lb-line muted"><i class="fas fa-user fa-fw me-1"></i><?= Html::encode(Lead::userLabel($lead->assignedTo)) ?></div>
                                <div class="lb-line lb-amount"><?= $value > 0 ? $inr($value) : '<span class="muted">No value</span>' ?></div>
                                <div class="lb-card-foot">
                                    <?php if ($isProject): ?>
                                        <span class="lb-date muted" title="Stage updated">
                                            <i class="far fa-clock fa-fw me-1"></i><?= Html::encode(Lead::formatDateTime($lead->project_stage_date ?: $lead->converted_date_time)) ?>
                                        </span>
                                    <?php elseif ($isClosedCol): ?>
                                        <span class="lb-date muted">
                                            <?= Html::encode($key === Lead::STAGE_CONVERTED
                                                ? 'Converted ' . Lead::formatDateTime($lead->converted_date_time)
                                                : 'Dropped ' . Lead::formatDateTime($lead->dropped_date_time)) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="lb-date<?= $state ? ' is-' . $state : '' ?>" title="Next follow-up">
                                            <i class="far fa-calendar fa-fw me-1"></i><?= Html::encode(Lead::formatDateTime($lead->meeting_reported_date)) ?>
                                            <?php if (isset($dueLabels[$state])): ?><span class="fu-chip is-<?= $state ?>"><?= $dueLabels[$state] ?></span><?php endif; ?>
                                        </span>
                                        <?php if ($canQuickFu): ?>
                                            <button type="button" class="lb-fu-btn" data-ui-modal="#fu-quick-modal"
                                                    data-url="<?= Url::to(['/lead-followers/create', 'id' => $lead->id]) ?>"
                                                    title="Log follow-up" aria-label="Log follow-up for <?= Html::encode($project) ?>">
                                                <i class="fas fa-calendar-check"></i>
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                        <?php if ($col['count'] > count($col['leads'])): ?>
                            <?= Html::a('+' . number_format($col['count'] - count($col['leads'])) . ' more in list view',
                                $isProject ? ['converted'] : ($key === Lead::STAGE_CONVERTED ? ['converted'] : ($key === Lead::STAGE_DROPPED ? ['dropped']
                                    : [$list, 'view' => 'list', 'priority' => Lead::STAGE_PRIORITY[$key]])),
                                ['class' => 'lb-more']) ?>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php if ($canQuickFu && !$isProject): ?><?= $this->render('_fu_modal') ?><?php endif; ?>

<?php if (\common\components\UserAccess::checkAccess('whatsapp/chat')): ?><?= $this->render('@backend/views/whatsapp/_drawer') ?><?php endif; ?>
