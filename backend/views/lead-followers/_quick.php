<?php
/**
 * Quick follow-up popup for the lead lists (loaded into #fu-quick-modal, saved by leads.js).
 *
 * @var \yii\web\View $this
 * @var \backend\models\LeadFollowers $model
 * @var \backend\models\Lead $lead
 * @var \backend\models\LeadFollowers|null $open  the lead's current open follow-up
 * @var array $users  user_id => username
 */

use backend\models\Lead;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$today  = date('Y-m-d');
$quick  = ['Tomorrow' => '+1 day', 'In 3 days' => '+3 days', 'Next week' => '+7 days', 'In 2 weeks' => '+14 days'];
$isOther = (int)$model->mode === Lead::MODE_OTHER;
?>
<?= Html::beginForm(Url::to(['/lead-followers/create', 'id' => $lead->id]), 'post', ['id' => 'fu-quick-form', 'class' => 'fu-quick', 'novalidate' => true]) ?>
    <div class="fu-quick-lead mb-3">
        <div class="fw-semibold"><i class="fas fa-diagram-project me-1 text-success"></i><?= Html::encode($lead->getProjectLabel()) ?></div>
        <div class="small text-muted">
            <?= Html::encode(implode(' · ', array_filter([$lead->contact_no, $lead->email]))) ?>
        </div>
    </div>

    <?php if ($open): ?>
        <div class="fu-quick-current mb-3">
            <div class="small text-muted mb-1">Current follow-up</div>
            <div><strong><?= Html::encode($open->getScheduledLabel()) ?></strong>
                · <?= Html::encode($open->subject ?: 'No subject') ?>
                · <?= Html::encode(Lead::modeLabel($open->mode)) ?>
                · <?= Html::encode(Lead::userLabel($open->assignedTo)) ?></div>
            <div class="form-check mt-2 mb-0">
                <input class="form-check-input" type="checkbox" name="close_followup" value="<?= (int)$open->id ?>" id="fu-quick-close" checked>
                <label class="form-check-label small" for="fu-quick-close">Mark it done when I save this follow-up</label>
            </div>
        </div>
    <?php endif; ?>

    <div class="alert alert-danger small py-2 d-none" id="fu-quick-error" role="alert"></div>

    <div class="row g-2">
        <div class="col-sm-6">
            <label class="form-label small mb-1" for="fu-quick-mode">Mode <span class="text-danger">*</span></label>
            <?= Html::dropDownList('LeadFollowers[mode]', $model->mode, Lead::modeOptions(), [
                'id' => 'fu-quick-mode', 'class' => 'form-select form-select-sm', 'data-other-mode' => '#fu-quick-other-wrap', 'data-field' => 'mode',
            ]) ?>
        </div>
        <div class="col-sm-6" id="fu-quick-other-wrap" style="<?= $isOther ? '' : 'display:none' ?>">
            <label class="form-label small mb-1" for="fu-quick-other">Other mode <span class="text-danger">*</span></label>
            <?= Html::textInput('LeadFollowers[other_mode]', $model->other_mode, [
                'id' => 'fu-quick-other', 'class' => 'form-control form-control-sm', 'maxlength' => 255, 'placeholder' => 'e.g. Google Meet', 'data-field' => 'other_mode',
            ]) ?>
        </div>
        <div class="col-12">
            <label class="form-label small mb-1" for="fu-quick-subject">Subject <span class="text-danger">*</span></label>
            <?= Html::textInput('LeadFollowers[subject]', $model->subject, [
                'id' => 'fu-quick-subject', 'class' => 'form-control form-control-sm', 'maxlength' => 255, 'required' => true, 'data-field' => 'subject',
            ]) ?>
        </div>
        <div class="col-12">
            <label class="form-label small mb-1" for="fu-quick-desc">Notes</label>
            <?= Html::textarea('LeadFollowers[description]', $model->description, [
                'id' => 'fu-quick-desc', 'class' => 'form-control form-control-sm', 'rows' => 3,
                'placeholder' => 'What was discussed / what needs to happen next…', 'data-field' => 'description',
            ]) ?>
        </div>

        <div class="col-12">
            <span class="form-label small mb-1 d-block">Next follow-up <span class="text-danger">*</span></span>
            <div class="fu-quick-dates mb-2" role="group" aria-label="Quick dates">
                <?php foreach ($quick as $label => $offset): $d = date('Y-m-d', strtotime($offset)); ?>
                    <button type="button" class="btn btn-outline-secondary btn-sm js-fu-date<?= $d === $model->follow_up_date ? ' active' : '' ?>"
                            data-date="<?= $d ?>"><?= $label ?></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="col-sm-6">
            <label class="form-label small mb-1" for="fu-quick-date">Date</label>
            <input type="date" name="LeadFollowers[follow_up_date]" id="fu-quick-date" class="form-control form-control-sm"
                   value="<?= Html::encode($model->follow_up_date) ?>" min="<?= $today ?>" required data-field="follow_up_date">
        </div>
        <div class="col-sm-6">
            <label class="form-label small mb-1" for="fu-quick-time">Time</label>
            <input type="time" name="LeadFollowers[follow_up_time]" id="fu-quick-time" class="form-control form-control-sm"
                   value="<?= Html::encode($model->follow_up_time) ?>" step="300" required data-field="follow_up_time">
        </div>
        <div class="col-12">
            <label class="form-label small mb-1" for="fu-quick-assigned">Assign to <span class="text-danger">*</span></label>
            <?= Html::dropDownList('LeadFollowers[assigned_to]', $model->assigned_to, $users, [
                'id' => 'fu-quick-assigned', 'class' => 'form-select form-select-sm', 'prompt' => 'Select employee', 'data-field' => 'assigned_to',
            ]) ?>
        </div>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
        <button type="submit" class="btn btn-primary btn-sm px-4"><i class="fas fa-check me-1"></i>Save Follow Up</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <?= Html::a('Full form (attachments)', ['/lead-followers/create', 'id' => $lead->id] + ($open ? ['followup' => $open->id] : []),
            ['class' => 'small ms-auto']) ?>
    </div>
<?= Html::endForm() ?>
