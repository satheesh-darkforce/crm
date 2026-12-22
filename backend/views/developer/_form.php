<?php
/** @var \yii\web\View $this */
/** @var \backend\models\Developer $developer */
/** @var \backend\models\User $user */
/** @var bool $isUpdate */
/** @var string $suggestedEmpCode */

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use kartik\date\DatePicker;
use backend\models\Developer;

$isUpdate = $isUpdate ?? false;
?>

<?php $form = ActiveForm::begin([
    'id'                     => 'developer-form',
    'options'                => ['enctype' => 'multipart/form-data'],
    'enableClientValidation' => true,
    'enableAjaxValidation'   => true,
    'successCssClass'        => '',
]); ?>

<p class="text-muted small mb-2">Fields with <span class="text-danger">*</span> are required.</p>


<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="row g-3">

            <!-- Row 1: Name, DOB, Date of Join, Branch -->
            <div class="col-md-3">
                <?= $form->field($developer, 'developer_name')->label('Employee Name')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 255, 'placeholder' => 'Full name']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'dob')->widget(DatePicker::class, [
                    'type'          => DatePicker::TYPE_INPUT,
                    'options'       => ['class' => 'form-control form-control-sm', 'placeholder' => 'YYYY-MM-DD'],
                    'pluginOptions' => ['autoclose' => true, 'format' => 'yyyy-mm-dd', 'endDate' => date('Y-m-d')],
                ]) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'doj')->label('Date of Join')->widget(DatePicker::class, [
                    'type'          => DatePicker::TYPE_INPUT,
                    'options'       => ['class' => 'form-control form-control-sm', 'placeholder' => 'YYYY-MM-DD'],
                    'pluginOptions' => ['autoclose' => true, 'format' => 'yyyy-mm-dd'],
                ]) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'branch')->label('Branch')->widget(\kartik\select2\Select2::class, ['data' => Developer::$branches, 'size' => \kartik\select2\Select2::SMALL, 'options' => ['placeholder' => 'Select Branch'], 'pluginOptions' => ['allowClear' => true, 'width' => '100%']]) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'mobile')->label('Mobile')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 20, 'placeholder' => '10-digit mobile']) ?>
            </div>

            <!-- Row 2: Alt Phone, Email, Official Email, Qualification -->
            <div class="col-md-3">
                <?= $form->field($developer, 'official_mobile_no')->label('Alt Phone Number')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 20, 'placeholder' => 'Alternate phone']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'email_id')->label('Email')->input('email', ['class' => 'form-control form-control-sm', 'maxlength' => 255, 'placeholder' => 'name@example.com']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'official_email_id')->label('Official Email')->input('email', ['class' => 'form-control form-control-sm', 'maxlength' => 50, 'placeholder' => 'name@greendivine.in']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'qualification')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 255, 'placeholder' => 'e.g. B.E. Computer Science']) ?>
            </div>

            <!-- Login account: the username + password this employee signs in with -->
            <?php
            $hasLogin   = $user && !$user->isNewRecord;
            $postedUser = Yii::$app->request->post('username');
            $loginName  = is_string($postedUser) ? $postedUser : ($hasLogin ? $user->username : '');
            $forceNext  = Yii::$app->request->isPost ? !empty(Yii::$app->request->post('force_change')) : true;
            ?>
            <div class="col-12">
                <div class="gd-account">
                    <div class="gd-account-head">
                        <span><i class="fas fa-key me-2"></i>Login account</span>
                        <small class="text-muted">
                            <?php if (!$isUpdate): ?>The employee signs in with this username and password.
                            <?php elseif ($hasLogin): ?>Change the username, or type a new password (leave blank to keep the current one).
                            <?php else: ?><span class="text-warning-emphasis">No login yet</span> — enter a username and password to let this employee sign in.<?php endif; ?>
                        </small>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="dev-username">Username <?= !$isUpdate || $hasLogin ? '<span class="text-danger">*</span>' : '' ?></label>
                            <input type="text" name="username" id="dev-username" value="<?= Html::encode($loginName) ?>"
                                   placeholder="e.g. arjun.rao" class="form-control form-control-sm"
                                   <?= !$isUpdate || $hasLogin ? 'required' : '' ?> maxlength="50" autocomplete="off" autocapitalize="none" spellcheck="false"
                                   pattern="[A-Za-z0-9][A-Za-z0-9._@\-]{2,49}" title="3–50 characters: letters, numbers, dot, dash, underscore or @ (no spaces)">
                            <div class="form-text">Letters, numbers, dot, dash, underscore or @ — no spaces.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="dev-password"><?= $isUpdate ? 'New password' : 'Password <span class="text-danger">*</span>' ?></label>
                            <div class="input-group input-group-sm">
                                <input type="password" name="password" id="dev-password" class="form-control form-control-sm"
                                       placeholder="<?= $isUpdate ? 'Leave blank to keep current' : 'At least 8 characters' ?>"
                                       <?= $isUpdate ? '' : 'required' ?> minlength="<?= \backend\models\User::PASSWORD_MIN ?>" autocomplete="new-password">
                                <button type="button" class="btn btn-outline-secondary js-pwd-toggle" data-target="#dev-password" title="Show / hide" aria-label="Show password"><i class="fas fa-eye"></i></button>
                                <button type="button" class="btn btn-outline-secondary js-pwd-generate" title="Generate a password" aria-label="Generate a password"><i class="fas fa-wand-magic-sparkles"></i></button>
                            </div>
                            <div class="form-text">At least <?= \backend\models\User::PASSWORD_MIN ?> characters with a letter and a number.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="dev-repeatpassword"><?= $isUpdate ? 'Repeat new password' : 'Repeat password <span class="text-danger">*</span>' ?></label>
                            <input type="password" name="repeatpassword" id="dev-repeatpassword" class="form-control form-control-sm"
                                   placeholder="Re-enter the password" <?= $isUpdate ? '' : 'required' ?> autocomplete="new-password">
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input type="hidden" name="force_change" value="0">
                                <input class="form-check-input" type="checkbox" name="force_change" value="1" id="dev-force-change" <?= $forceNext ? 'checked' : '' ?>>
                                <label class="form-check-label" for="dev-force-change">Ask the employee to choose their own password at the next login</label>
                            </div>
                        </div>
                        <?php
                        // Login role — decides which menus they see (Developer::ROLES).
                        $me          = Yii::$app->user->identity;
                        $curRole     = Developer::roleOf($isUpdate ? $user : null, $isUpdate ? $developer : null);
                        $assignable  = Developer::assignableRoles($me);
                        $isSelf      = $isUpdate && $me && $developer->user_id && (int) $developer->user_id === (int) $me->user_id;
                        $roleLocked  = $isSelf || !in_array($curRole, $assignable, true);
                        $pickedRole  = (string) Yii::$app->request->post('role', $curRole);
                        if (!in_array($pickedRole, $assignable, true)) { $pickedRole = $curRole; }
                        ?>
                        <div class="col-12">
                            <label class="form-label mb-1">Role <span class="text-danger">*</span></label>
                            <?php if ($roleLocked): ?>
                                <div class="form-control form-control-sm bg-light"><?= Html::encode(Developer::ROLES[$curRole]['label']) ?> <span class="text-muted small">— <?= Html::encode(Developer::ROLES[$curRole]['hint']) ?></span></div>
                                <div class="form-text"><?= $isSelf ? 'You cannot change your own role.' : ($assignable ? 'Only a Super admin can change this role.' : 'Only an Admin or Super admin can change the role.') ?></div>
                            <?php else: ?>
                                <div class="form-text mt-0 mb-2">Decides which menus they see after signing in. Everyone also keeps their own attendance, leave, permissions and holidays.</div>
                                <div class="d-flex flex-wrap gap-2" role="radiogroup" aria-label="Role">
                                    <?php foreach (Developer::ROLES as $rk => $r): if (!in_array($rk, $assignable, true)) { continue; } ?>
                                    <label class="btn btn-sm btn-outline-primary text-start js-role-opt<?= $rk === $pickedRole ? ' active' : '' ?>" style="max-width:240px">
                                        <input type="radio" class="form-check-input me-1" name="role" value="<?= $rk ?>" <?= $rk === $pickedRole ? 'checked' : '' ?>>
                                        <strong><?= Html::encode($r['label']) ?></strong>
                                        <span class="d-block small opacity-75 fw-normal"><?= Html::encode($r['hint']) ?></span>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                                <?php $this->registerJs("jQuery(document).on('change', 'input[name=role]', function () { jQuery('.js-role-opt').removeClass('active'); jQuery(this).closest('.js-role-opt').addClass('active'); });"); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Employment Type, Department, Designation -->
            <div class="col-md-3">
                <?= $form->field($developer, 'employment_type')->widget(\kartik\select2\Select2::class, ['data' => Developer::$employmentTypes, 'size' => \kartik\select2\Select2::SMALL, 'options' => ['placeholder' => 'Select Employment Type'], 'pluginOptions' => ['allowClear' => true, 'width' => '100%']]) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'department')->label('Department')->widget(\kartik\select2\Select2::class, ['data' => Developer::$departments, 'size' => \kartik\select2\Select2::SMALL, 'options' => ['placeholder' => 'Select Department'], 'pluginOptions' => ['allowClear' => true, 'width' => '100%']]) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'designation')->label('Designation')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 255, 'placeholder' => 'e.g. Sales Executive']) ?>
            </div>

            <!-- Emp Code, Team, Date of Join -->
            <div class="col-md-3">
                <?= $form->field($developer, 'emp_code')
                        ->label('Emp Code')
                        ->textInput([
                            'class'       => 'form-control form-control-sm',
                            'maxlength'   => 20,
                            'placeholder' => 'e.g. ' . \backend\models\Developer::formatEmpCode(1),
                        ])
                        ->hint($isUpdate ? false : 'Auto-generated — edit if you need a different code.') ?>
                <?php if (!$isUpdate): ?>
                    <?php /* The code we offered. The controller compares the submitted value
                             against this: if it's untouched but got taken while this form was
                             open, it silently rolls to the next free code instead of failing. */ ?>
                    <?= Html::hiddenInput('emp_code_auto', $suggestedEmpCode ?? '') ?>
                <?php endif; ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'team')->label('Team')->widget(\kartik\select2\Select2::class, ['data' => Developer::$teams, 'size' => \kartik\select2\Select2::SMALL, 'options' => ['placeholder' => 'Select Team'], 'pluginOptions' => ['allowClear' => true, 'width' => '100%']]) ?>
            </div>

            <?php if ($isUpdate): ?>
            <div class="col-md-3">
                <?= $form->field($developer, 'dor')->label('Date of Resignation')->widget(DatePicker::class, [
                    'type'          => DatePicker::TYPE_INPUT,
                    'options'       => ['class' => 'form-control form-control-sm', 'placeholder' => 'YYYY-MM-DD'],
                    'pluginOptions' => ['autoclose' => true, 'format' => 'yyyy-mm-dd'],
                ]) ?>
            </div>
            <?php endif; ?>

            <!-- Account Number, IFSC, Bank, Bank Branch -->
            <div class="col-md-3">
                <?= $form->field($developer, 'account_number')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 50, 'placeholder' => 'Bank account number']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'ifsc_code')->label('IFSC Code')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 50, 'placeholder' => 'e.g. HDFC0000123']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'bank')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 50, 'placeholder' => 'Bank name']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'bank_branch')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 50, 'placeholder' => 'Branch name']) ?>
            </div>

            <!-- Gross Salary, CL Backup, CL Allotted, Hiring Mode, ESI, PF, UAN, PAN -->
            <div class="col-md-3">
                <?= $form->field($developer, 'gross_salary')->input('number', ['step' => '0.01', 'class' => 'form-control form-control-sm', 'placeholder' => '0.00']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'cl_backup')->input('number', ['step' => '0.01', 'class' => 'form-control form-control-sm', 'placeholder' => 'Carry-forward leaves']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'cl_allotted')->label('CL Allotted (per month)')->input('number', ['step' => '0.01', 'class' => 'form-control form-control-sm', 'placeholder' => 'Leaves per month']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'hiring_mode')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 255, 'placeholder' => 'e.g. Referral, Campus, Job portal']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'esi_details')->label('ESI Number')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 50, 'placeholder' => 'ESI number']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'pf_details')->label('PF Number')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 50, 'placeholder' => 'PF number']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'uan_details')->label('UAN Number')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 50, 'placeholder' => 'UAN number']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($developer, 'pan')->label('PAN Number')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 50, 'placeholder' => 'e.g. ABCDE1234F']) ?>
            </div>

            <!-- Profile Photo -->
            <div class="col-md-3">
                <?= $form->field($developer, 'profile_photo')->label('Profile Photo')->fileInput(['accept' => 'image/jpeg,image/png,image/gif,image/webp']) ?>
                <?php if ($isUpdate && $developer->profile_photo): ?>
                    <small class="text-muted">Current: <?= Html::encode($developer->profile_photo) ?></small>
                <?php endif; ?>
            </div>

            <!-- Address (full width) -->
            <div class="col-md-3">
                <?= $form->field($developer, 'address')->label('Address')->textarea(['rows' => 4, 'class' => 'form-control form-control-sm', 'maxlength' => 255, 'placeholder' => 'Street, area, city, state, pincode']) ?>
            </div>

        </div>
    </div>
</div>

<!-- Salary Management (requirement #1) -->
<?php
// Each component renders a "Applicable?" select + an amount input that is shown
// only when the select is "Applicable". $statusOpts drives the select.
$statusOpts = [0 => 'Not Applicable', 1 => 'Applicable'];
// PF / ESI / Professional Tax are per-employee Applicable toggles (their amounts
// are computed from the Manage Deductions settings). Incentive / Allowance carry
// a per-employee amount.
$salaryComponents = [
    'pf'               => ['status' => 'pf_status',               'label' => 'PF',               'toggleOnly' => true],
    'esi'              => ['status' => 'esi_status',              'label' => 'ESI',              'toggleOnly' => true],
    'professional_tax' => ['status' => 'professional_tax_status', 'label' => 'Professional Tax', 'toggleOnly' => true],
    'incentive'        => ['status' => 'incentive_status',        'label' => 'Incentive',        'amounts' => ['incentive_amount' => 'Incentive Amount (₹)']],
    'allowance'        => ['status' => 'allowance_applicable',    'label' => 'Allowance',        'amounts' => ['allowance_amount' => 'Allowance Amount (₹)']],
];
?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-transparent fw-semibold">Salary Management</div>
    <div class="card-body">
        <div class="row g-3">

            <!-- Master switch: only "salary applicable" employees appear on Create Payslip -->
            <div class="col-md-4">
                <?= $form->field($developer, 'is_salary_applicable')->dropDownList(
                    $statusOpts,
                    ['class' => 'form-select form-select-sm']
                ) ?>
            </div>
            <div class="col-md-8 d-flex align-items-center">
                <small class="text-muted">Only employees marked <strong>Salary Applicable = Applicable</strong> are listed on the Create Payslip screen.</small>
            </div>

            <?php foreach ($salaryComponents as $c):
                $toggleOnly = !empty($c['toggleOnly']);
                $shown      = (int)$developer->{$c['status']} === 1;
            ?>
            <div class="col-md-6">
                <div class="row g-2 align-items-start">
                    <div class="col-6">
                        <?= $form->field($developer, $c['status'])->label($c['label'] . ' Applicable')->dropDownList(
                            $statusOpts,
                            ['class' => 'form-select form-select-sm salary-status', 'data-target' => $c['status']]
                        ) ?>
                    </div>
                    <?php if (!$toggleOnly): ?>
                    <?php foreach ($c['amounts'] as $field => $label): ?>
                    <div class="col-6 salary-amount-wrap" data-group="<?= $c['status'] ?>"
                         style="<?= $shown ? '' : 'display:none' ?>">
                        <?= $form->field($developer, $field)->label($label)->input('number', [
                            'step' => '0.01', 'min' => 0, 'class' => 'form-control form-control-sm', 'placeholder' => '0.00',
                        ]) ?>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>

        </div>
    </div>
</div>

<div class="d-flex gap-2">
    <?= Html::submitButton($isUpdate ? 'Update Employee' : 'Submit', ['class' => 'btn btn-primary submit_btn']) ?>
    <?= Html::a('Cancel', ['index'], ['class' => 'btn btn-secondary']) ?>
</div>

<?php ActiveForm::end(); ?>
<?php \backend\components\FormFields::register($this, 'employee', $developer, 'developer-form', true); /* Company Settings → Form fields */ ?>

<?php $this->registerJs(<<<JS
// Show a component's amount field(s) only when its "Applicable" select = Applicable (1).
// PF/ESI have two wraps (employee + employer) sharing the same data-group.
jQuery('.salary-status').each(function () {
    var sel = this;
    function sync() {
        var target = sel.getAttribute('data-target');
        jQuery('.salary-amount-wrap[data-group="' + target + '"]')
            .css('display', sel.value === '1' ? '' : 'none');
    }
    jQuery(sel).on('change', sync);
    sync();
});
JS, \yii\web\View::POS_READY); ?>

<script>
// Date of birth / Date of join: check together whenever either changes, and on submit.
// Runs after load: jQuery and the date pickers are added at the end of the page.
document.addEventListener("DOMContentLoaded", function () {
    var MIN_AGE = <?= Developer::MIN_JOIN_AGE ?>;
    var $form = jQuery('#developer-form'), $dob = jQuery('#developer-dob'), $doj = jQuery('#developer-doj');
    if (!$dob.length || !$doj.length) { return; }
    function parse(v) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(v || '').trim());
        if (!m) { return null; }
        var d = new Date(+m[1], +m[2] - 1, +m[3]);
        return d.getMonth() === +m[2] - 1 ? d : null;
    }
    function fmt(d) { return d.toLocaleDateString('en-GB', {day: '2-digit', month: 'short', year: 'numeric'}); }
    function problem() {
        var dob = parse($dob.val()), doj = parse($doj.val()), today = new Date();
        today.setHours(0, 0, 0, 0);
        if (dob && dob > today) { return {field: 'developer-dob', msg: 'Date of birth cannot be in the future.'}; }
        if (!dob || !doj) { return null; }
        if (doj <= dob) { return {field: 'developer-doj', msg: 'Date of join must be after the date of birth (' + fmt(dob) + ').'}; }
        var adult = new Date(dob.getFullYear() + MIN_AGE, dob.getMonth(), dob.getDate());
        if (doj < adult) {
            return {field: 'developer-doj', msg: 'Must be on or after ' + fmt(adult) + ' (age ' + MIN_AGE + ' on joining).',
                    alert: 'The employee must be at least ' + MIN_AGE + ' years old on the date of join. With this date of birth, the date of join must be on or after ' + fmt(adult) + '.'};
        }
        return null;
    }
    function show(alertUser) {
        var p = problem();
        ['developer-dob', 'developer-doj'].forEach(function (id) {
            var mine = p && p.field === id;
            $form.yiiActiveForm('updateAttribute', id, mine ? [p.msg] : []);
        });
        if (p && alertUser && window.Swal) {
            Swal.fire({icon: 'warning', title: 'Check the dates', text: p.alert || p.msg, confirmButtonText: 'OK'});
        }
        return !p;
    }
    var last = '';
    function onChange() {
        var key = $dob.val() + '|' + $doj.val();
        if (key === last) { return; }   // datepicker fires change more than once
        last = key; show(true);
    }
    $dob.add($doj).on('change', onChange);
    // After Yii's own checks pass, block the submit if the dates still conflict.
    $form.on('beforeSubmit', function () { return show(true); });
});
</script>
<script>
(function () {
    var form = document.getElementById('developer-form');
    var pwd = document.getElementById('dev-password'), rep = document.getElementById('dev-repeatpassword');
    var isUpdate = <?= $isUpdate ? 'true' : 'false' ?>, min = <?= \backend\models\User::PASSWORD_MIN ?>;
    document.querySelectorAll('.js-pwd-toggle').forEach(function (b) {
        b.addEventListener('click', function () {
            var el = document.querySelector(b.getAttribute('data-target')), show = el.type === 'password';
            el.type = rep.type = show ? 'text' : 'password';
            b.querySelector('i').className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
        });
    });
    document.querySelectorAll('.js-pwd-generate').forEach(function (b) {
        b.addEventListener('click', function () {
            var L = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ', D = '23456789', A = L + D, r = new Uint32Array(12), p;
            do {
                crypto.getRandomValues(r); p = '';
                for (var i = 0; i < 10; i++) { p += A[r[i] % A.length]; }
            } while (!/[A-Za-z]/.test(p) || !/\d/.test(p));
            pwd.value = rep.value = p; pwd.type = rep.type = 'text';
            document.querySelectorAll('.js-pwd-toggle i').forEach(function (i) { i.className = 'fas fa-eye-slash'; });
            Swal.fire({icon: 'info', title: 'Password generated', html: 'Share it with the employee:<br><code style="font-size:1.2rem">' + p + '</code>', confirmButtonText: 'OK'});
        });
    });
    form.addEventListener('submit', function (e) {
        var p = pwd.value, msg = '';
        if (!(isUpdate && !p && !rep.value)) {
            if (p.length < min) { msg = 'The password must be at least ' + min + ' characters.'; }
            else if (!/[A-Za-z]/.test(p) || !/\d/.test(p)) { msg = 'The password must contain at least one letter and one number.'; }
            else if (p !== rep.value) { msg = 'The passwords do not match.'; }
        }
        if (msg) { e.preventDefault(); Swal.fire({icon: 'error', title: 'Check the password', text: msg}); (p !== rep.value && p.length >= min ? rep : pwd).focus(); }
    });
})();
</script>
