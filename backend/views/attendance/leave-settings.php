<?php
/** @var \yii\web\View $this */
/** @var \backend\models\LeaveSettings $model */

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;

$this->title = 'Leave Settings';

$durationOptions = [
    '' => 'Select Duration',
    '01:00:00' => '1 Hour',
    '02:00:00' => '2 Hours',
    '03:00:00' => '3 Hours',
    '04:00:00' => '4 Hours',
    '05:00:00' => '5 Hours',
    '06:00:00' => '6 Hours',
    '07:00:00' => '7 Hours',
    '08:00:00' => '8 Hours',
];

// Net working hours (stored as minutes) in half-hour steps.
$hourOptions = static function (int $fromMin, int $toMin): array {
    $o = [];
    for ($m = $fromMin; $m <= $toMin; $m += 30) {
        $o[$m] = intdiv($m, 60) . 'h' . ($m % 60 ? ' 30m' : '');
    }
    return $o;
};
?>

<div class="ui-page leave-settings">
    <div class="ui-head">
        <div>
            <h1>Leave Settings</h1>
            <div class="ui-sub">Permission limits, grace time, CL quota, and working hours &amp; breaks</div>
        </div>
    </div>
    <div class="card border-0 shadow-sm" style="max-width:720px">
        <div class="card-body">
            <?php $form = ActiveForm::begin([
                'id'      => 'leave-settings-form',
                'method'  => 'post',
                'options' => ['class' => 'row g-3'],
            ]); ?>

            <div class="col-md-6">
                <?= $form->field($model, 'monthly_allowed_cl')->label('Monthly Allowed CL <span class="text-danger">*</span>', ['encode' => false])->textInput([
                    'class'       => 'form-control form-control-sm',
                    'type'        => 'number',
                    'min'         => 1,
                    'max'         => 10,
                    'placeholder' => 'e.g. 1 (between 1 and 10)',
                ]) ?>
            </div>

            <div class="col-md-6">
                <?= $form->field($model, 'no_of_permissions')->label('No. of Permissions Allowed Per Month <span class="text-danger">*</span>', ['encode' => false])->textInput([
                    'class' => 'form-control form-control-sm',
                    'type'  => 'number',
                    'min'   => 1,
                    'max'   => 20,
                    'placeholder' => 'e.g. 2 (between 1 and 20)',
                ]) ?>
            </div>

            <div class="col-md-6">
                <?= $form->field($model, 'duration')->label('Duration Per Permission (in hours) <span class="text-danger">*</span>', ['encode' => false])->widget(\kartik\select2\Select2::class, ['data' => $durationOptions, 'size' => \kartik\select2\Select2::SMALL, 'pluginOptions' => ['width' => '100%']]) ?>
            </div>

            <div class="col-md-6">
                <?= $form->field($model, 'check_in_grace_time')->label('Check-in Grace Time (in minutes) <span class="text-danger">*</span>', ['encode' => false])->textInput([
                    'class' => 'form-control form-control-sm',
                    'type'  => 'number',
                    'min'   => 0,
                    'max'   => 120,
                    'placeholder' => 'e.g. 15 (0 to 120)',
                ]) ?>
            </div>

            <div class="col-12 pt-2">
                <h6 class="mb-1 fw-semibold"><i class="fas fa-business-time me-1 text-primary"></i>Working hours &amp; breaks</h6>
                <p class="small text-muted mb-0">Employees check in, take breaks and check out from the clock in the header.
                    Net working time = check-out − check-in − breaks; approved permission hours count as worked.</p>
            </div>

            <div class="col-md-4">
                <?= $form->field($model, 'full_day_minutes')->label('Full day — net work <span class="text-danger">*</span>', ['encode' => false])
                    ->dropDownList($hourOptions(240, 720), ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-md-4">
                <?= $form->field($model, 'half_day_minutes')->label('Half day — net work <span class="text-danger">*</span>', ['encode' => false])
                    ->dropDownList($hourOptions(60, 480), ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-md-4">
                <?= $form->field($model, 'break_allowance_minutes')->label('Break allowance / day (minutes) <span class="text-danger">*</span>', ['encode' => false])->textInput([
                    'class' => 'form-control form-control-sm', 'type' => 'number', 'min' => 0, 'max' => 240, 'step' => 5,
                ])->hint('Shown to employees as a guide; breaks always pause working time.') ?>
            </div>

            <div class="col-12">
                <?= $form->field($model, 'track_work_hours')->checkbox([
                    'label' => 'Deduct for short working hours — below the half-day hours = 1 day LOP, between half and full day = ½ day LOP',
                ]) ?>
                <div class="small text-muted">A day charged for short hours is not also counted as a late mark. Days an admin excuses on the attendance screen are never charged.</div>
            </div>

            <div class="col-12">
                <?= Html::submitButton('Save Settings', ['class' => 'btn btn-primary btn-sm']) ?>
                <?= Html::a('Cancel', ['index'], ['class' => 'btn btn-outline-secondary btn-sm ms-1']) ?>
            </div>

            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>
