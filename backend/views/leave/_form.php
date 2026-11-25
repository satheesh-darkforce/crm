<?php
/**
 * Leave request form — shared by create and update.
 *
 * @var \yii\web\View $this
 * @var \backend\models\LeaveRequests $model
 * @var \backend\models\Developer[] $developers     admin: the employee picker
 * @var bool $isAdmin
 * @var \backend\models\Developer|null $selfDeveloper  employee: who is requesting
 * @var string $submitLabel
 */

use backend\models\LeaveRequests;
use kartik\date\DatePicker;
use kartik\select2\Select2;
use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use yii\helpers\ArrayHelper;
use yii\helpers\Json;

$req = '<span class="text-danger">*</span>';

// Same window the controller enforces: employees from tomorrow, admins up to 100 days back.
$minDate = $isAdmin ? date('Y-m-d', strtotime('-100 days')) : date('Y-m-d', strtotime('+1 day'));
$maxDate = date('Y-m-d', strtotime('+30 days'));

$isHalf = $model->isHalfDayLeave();

// CL balance per employee for the side panel.
$clBalance = $isAdmin
    ? ArrayHelper::map($developers, 'id', fn($d) => (float)$d->cl_backup)
    : ($selfDeveloper ? [$selfDeveloper->id => (float)$selfDeveloper->cl_backup] : []);
$currentDevId = $isAdmin ? $model->developer_id : ($selfDeveloper->id ?? null);
?>
<style>
.lv-grid{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:1rem;align-items:start}
@media (max-width: 992px){.lv-grid{grid-template-columns:1fr}}
.lv-card{background:#fff;border:1px solid var(--app-border);border-radius:12px;box-shadow:var(--app-shadow)}
.lv-card-body{padding:1.25rem}
.lv-step{font-size:.7rem;text-transform:uppercase;letter-spacing:.08em;color:var(--app-text-muted);font-weight:700;margin:0 0 .6rem}
.lv-seg{display:inline-flex;border:1px solid var(--app-border);border-radius:8px;overflow:hidden}
.lv-seg input{position:absolute;opacity:0;pointer-events:none}
.lv-seg label{padding:.4rem .95rem;font-size:.85rem;cursor:pointer;margin:0;color:var(--app-text);background:#fff;border-right:1px solid var(--app-border)}
.lv-seg label:last-of-type{border-right:0}
.lv-seg input:checked + label{background:var(--app-accent);color:#fff}
.lv-seg input:focus-visible + label{outline:2px solid var(--app-accent);outline-offset:-2px}
.lv-days-pill{display:inline-flex;align-items:center;gap:.35rem;background:var(--app-accent-soft);color:var(--app-accent-hover);border-radius:999px;padding:.2rem .7rem;font-size:.8rem;font-weight:600}
.lv-side h3{font-size:.9rem;font-weight:600;margin:0 0 .75rem;display:flex;align-items:center;gap:.45rem}
.lv-side h3 i{color:var(--app-accent)}
.lv-bal{display:flex;align-items:baseline;gap:.35rem}
.lv-bal .v{font-size:1.8rem;font-weight:700;color:var(--app-text-strong);line-height:1}
.lv-bal .u{color:var(--app-text-muted);font-size:.85rem}
.lv-rules{list-style:none;padding:0;margin:0;font-size:.82rem;color:var(--app-text-muted)}
.lv-rules li{display:flex;gap:.5rem;padding:.4rem 0;border-top:1px dashed var(--app-border)}
.lv-rules li:first-child{border-top:0;padding-top:0}
.lv-rules i{color:var(--app-accent);margin-top:.2rem;width:14px;text-align:center}
</style>

<?php $form = ActiveForm::begin(['id' => 'leave-requests-form']); ?>
<div class="lv-grid">
    <div class="lv-card">
        <div class="lv-card-body">
            <?php if ($model->hasErrors()): ?>
            <div class="alert alert-danger py-2 mb-3">
                <?php foreach ($model->getFirstErrors() as $err): ?>
                    <div class="small"><?= Html::encode($err) ?></div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="row g-3">
                <?php if ($isAdmin): ?>
                <div class="col-md-7">
                    <label class="form-label">Employee <?= $req ?></label>
                    <?= Select2::widget([
                        'name'          => 'developer_id',
                        'value'         => $model->developer_id,
                        'data'          => ArrayHelper::map($developers, 'id', 'developer_name'),
                        'options'       => ['placeholder' => 'Select employee', 'id' => 'leave-employee'],
                        'pluginOptions' => ['allowClear' => true, 'width' => '100%'],
                    ]) ?>
                </div>
                <?php elseif ($selfDeveloper): ?>
                <div class="col-12">
                    <div class="small text-muted">Requesting as <strong class="text-dark"><?= Html::encode($selfDeveloper->developer_name) ?></strong></div>
                </div>
                <?php endif; ?>

                <div class="col-12">
                    <label class="form-label d-block">Duration <?= $req ?></label>
                    <div class="lv-seg" role="radiogroup" aria-label="Duration">
                        <input type="radio" name="duration" id="dur-full" value="full" <?= !$isHalf ? 'checked' : '' ?>>
                        <label for="dur-full"><i class="fas fa-sun me-1"></i>Full day(s)</label>
                        <input type="radio" name="duration" id="dur-half" value="half" <?= $isHalf ? 'checked' : '' ?>>
                        <label for="dur-half"><i class="fas fa-circle-half-stroke me-1"></i>Half day</label>
                    </div>
                </div>

                <div class="col-12" id="leave-session-wrap" style="<?= $isHalf ? '' : 'display:none' ?>">
                    <label class="form-label d-block">Which half? <?= $req ?></label>
                    <div class="lv-seg" role="radiogroup" aria-label="Session">
                        <input type="radio" name="permission_session" id="ses-am" value="<?= LeaveRequests::SESSION_MORNING ?>" <?= (int)$model->permission_session !== LeaveRequests::SESSION_EVENING ? 'checked' : '' ?>>
                        <label for="ses-am">Morning (first half)</label>
                        <input type="radio" name="permission_session" id="ses-pm" value="<?= LeaveRequests::SESSION_EVENING ?>" <?= (int)$model->permission_session === LeaveRequests::SESSION_EVENING ? 'checked' : '' ?>>
                        <label for="ses-pm">Evening (second half)</label>
                    </div>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="filter-from-date"><span id="from-label"><?= $isHalf ? 'Date' : 'From date' ?></span> <?= $req ?></label>
                    <?= DatePicker::widget([
                        'name'          => 'from_date',
                        'value'         => $model->from_date,
                        'type'          => DatePicker::TYPE_INPUT,
                        'options'       => ['id' => 'filter-from-date', 'class' => 'form-control form-control-sm', 'readonly' => true, 'placeholder' => 'Pick a date'],
                        'pluginOptions' => ['autoclose' => true, 'format' => 'yyyy-mm-dd', 'todayHighlight' => true,
                            'startDate' => $minDate, 'endDate' => $maxDate,
                        ],
                    ]) ?>
                </div>

                <div class="col-md-6" id="leave-todate-wrap" style="<?= $isHalf ? 'display:none' : '' ?>">
                    <label class="form-label" for="filter-to-date">To date <?= $req ?></label>
                    <?= DatePicker::widget([
                        'name'          => 'to_date',
                        'value'         => $model->to_date,
                        'type'          => DatePicker::TYPE_INPUT,
                        'options'       => ['id' => 'filter-to-date', 'class' => 'form-control form-control-sm', 'readonly' => true, 'placeholder' => 'Pick a date'],
                        'pluginOptions' => ['autoclose' => true, 'format' => 'yyyy-mm-dd', 'todayHighlight' => true,
                            'startDate' => $minDate, 'endDate' => $maxDate,
                        ],
                    ]) ?>
                </div>

                <div class="col-md-4" id="leave-days-wrap">
                    <label class="form-label" for="leave-days">No. of days <?= $req ?></label>
                    <?= Html::input('number', 'no_of_days', $isHalf ? 0.5 : ($model->no_of_days ?: 1), [
                        'id'       => 'leave-days',
                        'class'    => 'form-control form-control-sm',
                        'step'     => '0.5',
                        'min'      => '0.5',
                        'required' => true,
                        'readonly' => $isHalf,
                    ]) ?>
                    <div class="form-text" id="leave-days-hint">Filled in from the dates — lower it for a half day.</div>
                </div>

                <div class="col-md-8">
                    <label class="form-label" for="leave-reason">Reason <?= $req ?></label>
                    <?= Html::input('text', 'reason', $model->reason, [
                        'id'          => 'leave-reason',
                        'class'       => 'form-control form-control-sm',
                        'placeholder' => 'e.g. Family function, medical appointment',
                        'maxlength'   => 2000,
                        'required'    => true,
                    ]) ?>
                </div>

                <div class="col-12">
                    <label class="form-label" for="leave-description">Details <span class="text-muted fw-normal">(optional)</span></label>
                    <?= Html::textarea('description', $model->description, [
                        'id'          => 'leave-description',
                        'class'       => 'form-control form-control-sm',
                        'rows'        => 3,
                        'placeholder' => 'Anything the approver should know…',
                        'maxlength'   => 5000,
                    ]) ?>
                </div>
            </div>

            <div class="d-flex align-items-center gap-3 mt-4 pt-3 border-top">
                <?= Html::submitButton('<i class="fas fa-paper-plane me-1"></i>' . Html::encode($submitLabel), ['class' => 'btn btn-primary btn-sm px-4', 'encode' => false]) ?>
                <span class="lv-days-pill d-none" id="leave-summary"></span>
            </div>
        </div>
    </div>

    <aside class="lv-side">
        <div class="lv-card mb-3">
            <div class="lv-card-body">
                <h3><i class="fas fa-wallet"></i> Leave balance</h3>
                <div id="lv-bal-empty" class="small text-muted"<?= $currentDevId ? ' style="display:none"' : '' ?>>Select an employee to see their balance.</div>
                <div id="lv-bal-box"<?= $currentDevId ? '' : ' style="display:none"' ?>>
                    <div class="lv-bal"><span class="v" id="lv-bal-value">0</span><span class="u">CL day(s) available</span></div>
                    <div class="small mt-2" id="lv-bal-note"></div>
                </div>
            </div>
        </div>
        <div class="lv-card">
            <div class="lv-card-body">
                <h3><i class="fas fa-circle-info"></i> Good to know</h3>
                <ul class="lv-rules">
                    <?php if ($isAdmin): ?>
                    <li><i class="fas fa-calendar-days"></i><span>Dates can go up to 100 days back and 30 days ahead.</span></li>
                    <?php else: ?>
                    <li><i class="fas fa-calendar-days"></i><span>Request from tomorrow up to 30 days ahead. For today, ask your manager.</span></li>
                    <?php endif; ?>
                    <li><i class="fas fa-circle-half-stroke"></i><span>A half day counts as 0.5 day and is a single date.</span></li>
                    <li><i class="fas fa-wallet"></i><span>Approved leave uses CL first; anything beyond the balance is loss of pay.</span></li>
                    <li><i class="fas fa-pen"></i><span>A request can be edited or cancelled until it is approved.</span></li>
                </ul>
            </div>
        </div>
    </aside>
</div>
<?php ActiveForm::end(); ?>
<?php
$clJson = Json::htmlEncode((object)$clBalance);
$devJs  = Json::htmlEncode($currentDevId ? (string)$currentDevId : '');
$this->registerJs(<<<JS
(function ($) {
    var CL = {$clJson};
    var \$from = $('#filter-from-date'), \$to = $('#filter-to-date'), \$days = $('#leave-days');
    var daysTouched = false;

    function isHalf() { return $('input[name="duration"]:checked').val() === 'half'; }

    function span() {
        var f = \$from.val(), t = \$to.val();
        if (!f || !t || t < f) { return 0; }
        return Math.round((Date.parse(t + 'T00:00:00') - Date.parse(f + 'T00:00:00')) / 86400000) + 1;
    }

    function refresh() {
        var half = isHalf();
        $('#leave-session-wrap').toggle(half);
        $('#leave-todate-wrap').toggle(!half);
        $('#from-label').text(half ? 'Date' : 'From date');
        \$days.prop('readonly', half);
        if (half) {
            \$days.val('0.5');
            $('#leave-days-hint').text('A half day is always 0.5.');
        } else {
            var s = span();
            if (s && (!daysTouched || parseFloat(\$days.val()) > s)) { \$days.val(s); }
            $('#leave-days-hint').text(s ? s + ' calendar day(s) selected — lower it for a half day.' : 'Filled in from the dates — lower it for a half day.');
        }
        var d = parseFloat(\$days.val()) || 0;
        var ok = half ? !!\$from.val() : span() > 0;
        $('#leave-summary').toggleClass('d-none', !ok).html('<i class="fas fa-calendar-check"></i>' + d + ' day' + (d === 1 ? '' : 's') + ' of leave');
        refreshBalance(d);
    }

    function refreshBalance(days) {
        var dev = $('#leave-employee').length ? String($('#leave-employee').val() || '') : {$devJs};
        var has = dev !== '' && Object.prototype.hasOwnProperty.call(CL, dev);
        $('#lv-bal-empty').toggle(!has);
        $('#lv-bal-box').toggle(has);
        if (!has) { return; }
        var bal = parseFloat(CL[dev]) || 0;
        $('#lv-bal-value').text(bal);
        var note = $('#lv-bal-note');
        if (!days) { note.text('').removeClass('text-success text-warning'); return; }
        if (days <= bal) {
            note.text('Covered by CL if approved.').removeClass('text-warning').addClass('text-success');
        } else {
            note.text((days - bal) + ' day(s) would be loss of pay.').removeClass('text-success').addClass('text-warning');
        }
    }

    $(document).on('keydown', '#filter-from-date, #filter-to-date', function (e) { e.preventDefault(); });
    \$from.on('changeDate', function (e) {
        if (e.date) {
            \$to.kvDatepicker('setStartDate', e.date);
            if (!\$to.val() || \$to.val() < \$from.val()) { \$to.kvDatepicker('update', \$from.val()); }
        }
        refresh();
    });
    \$to.on('changeDate', refresh);
    \$days.on('input', function () { daysTouched = true; refresh(); });
    $('input[name="duration"]').on('change', refresh);
    $('#leave-employee').on('change', refresh);

    $('#leave-requests-form').on('submit', function (e) {
        var f = \$from.val(), t = \$to.val(), msg = '';
        if (!f) { msg = 'Please pick the leave date.'; }
        else if (!isHalf() && (!t || t < f)) { msg = 'To date must be on or after the from date.'; }
        if (msg) {
            e.preventDefault();
            if (window.Swal) { Swal.fire({icon: 'error', title: 'Check the dates', text: msg}); } else { alert(msg); }
        }
    });

    refresh();
})(jQuery);
JS);
