<?php
/**
 * Deactivate / Reactivate popups for an employee. Open with a button carrying
 *   data-bs-toggle="modal" data-bs-target="#deactivateModal" data-id="…" data-name="…" data-doj="Y-m-d"
 *   data-bs-toggle="modal" data-bs-target="#reactivateModal" data-id="…" data-name="…" data-username="…" data-needs-login="0|1"
 *
 * @var \yii\web\View $this
 * @var string $return  'index' | 'view' — where Deactivate comes back to on a validation error
 */

use backend\models\User;
use kartik\date\DatePicker;
use yii\bootstrap5\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$min = User::PASSWORD_MIN;
?>
<div class="modal fade" id="deactivateModal" tabindex="-1" aria-labelledby="deactivateModalTitle" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" id="deactivateForm" action="">
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                <input type="hidden" name="return" value="<?= Html::encode($return ?? 'index') ?>">
                <div class="modal-header">
                    <h5 class="modal-title" id="deactivateModalTitle"><i class="fas fa-user-minus me-2 text-danger"></i>Move to Ex-Employees</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3"><strong id="deactivateName"></strong> will be moved to Ex-Employees.</p>
                    <label class="form-label" for="deactivate-dor">Relieving date <span class="text-danger">*</span></label>
                    <?= DatePicker::widget([
                        'name'          => 'dor',
                        'value'         => date('Y-m-d'),
                        'type'          => DatePicker::TYPE_INPUT,
                        'options'       => ['id' => 'deactivate-dor', 'class' => 'form-control form-control-sm', 'autocomplete' => 'off', 'required' => true],
                        'pluginOptions' => ['autoclose' => true, 'format' => 'yyyy-mm-dd', 'todayHighlight' => true],
                    ]) ?>
                    <div class="form-text mb-3" id="deactivateDojHint"></div>
                    <ul class="small text-muted mb-0 ps-3">
                        <li>Their login stops working and the mobile app is signed out.</li>
                        <li>Attendance, leave and payslip history is kept.</li>
                        <li>You can bring them back any time from <em>Ex-Employees → Reactivate</em>.</li>
                    </ul>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-user-minus me-1"></i>Move to Ex-Employees</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="reactivateModal" tabindex="-1" aria-labelledby="reactivateModalTitle" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" id="reactivateForm" action="" novalidate>
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="reactivateModalTitle"><i class="fas fa-user-check me-2 text-success"></i>Reactivate employee</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3"><strong id="reactivateName"></strong> will be moved back to active employees.</p>
                    <div id="reactivateKeepLogin" class="alert alert-light border small mb-0">
                        <i class="fas fa-key me-1 text-primary"></i> Their old login <code id="reactivateUsername"></code> will work again with the same password.
                    </div>
                    <div id="reactivateNewLogin" class="d-none">
                        <div class="alert alert-light border small mb-3">Their old login cannot be reused — set a new one. They will choose their own password at the first sign-in.</div>
                        <label class="form-label" for="reactivate-username">Username <span class="text-danger">*</span></label>
                        <input type="text" name="username" id="reactivate-username" class="form-control form-control-sm mb-3" autocomplete="off" placeholder="e.g. arjun.rao">
                        <label class="form-label" for="reactivate-password">Temporary password <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm mb-1">
                            <input type="text" name="password" id="reactivate-password" class="form-control form-control-sm" autocomplete="new-password" minlength="<?= $min ?>">
                            <button type="button" class="btn btn-outline-secondary" id="reactivate-generate" title="Generate a password"><i class="fas fa-wand-magic-sparkles"></i> Generate</button>
                        </div>
                        <div class="form-text">At least <?= $min ?> characters with a letter and a number.</div>
                    </div>
                    <div class="alert alert-danger py-2 small mt-3 mb-0 d-none" id="reactivate-error" role="alert"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-user-check me-1"></i>Reactivate</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php
$deactivateUrl = Json::htmlEncode(Url::to(['/developer/delete', 'id' => '__ID__']));
$reactivateUrl = Json::htmlEncode(Url::to(['/developer/reactivate', 'id' => '__ID__']));
$this->registerJs(<<<JS
(function () {
    var dm = document.getElementById('deactivateModal');
    if (dm) {
        dm.addEventListener('show.bs.modal', function (e) {
            var b = e.relatedTarget; if (!b) { return; }
            document.getElementById('deactivateForm').action = {$deactivateUrl}.replace('__ID__', b.dataset.id);
            document.getElementById('deactivateName').textContent = b.dataset.name || '';
            var doj = b.dataset.doj || '';
            document.getElementById('deactivateDojHint').textContent = doj ? 'Joined on ' + doj + ' — the relieving date must be on or after it.' : '';
            if (doj && window.jQuery) { jQuery('#deactivate-dor').kvDatepicker('setStartDate', doj); }
        });
    }

    var rm = document.getElementById('reactivateModal');
    if (!rm) { return; }
    var form = document.getElementById('reactivateForm'), err = document.getElementById('reactivate-error');
    var user = document.getElementById('reactivate-username'), pwd = document.getElementById('reactivate-password');
    var needsLogin = false, min = {$min};
    rm.addEventListener('show.bs.modal', function (e) {
        var b = e.relatedTarget; if (!b) { return; }
        form.action = {$reactivateUrl}.replace('__ID__', b.dataset.id);
        document.getElementById('reactivateName').textContent = b.dataset.name || '';
        document.getElementById('reactivateUsername').textContent = b.dataset.username || '';
        needsLogin = b.dataset.needsLogin === '1';
        document.getElementById('reactivateKeepLogin').classList.toggle('d-none', needsLogin);
        document.getElementById('reactivateNewLogin').classList.toggle('d-none', !needsLogin);
        err.classList.add('d-none'); user.value = ''; pwd.value = '';
    });
    document.getElementById('reactivate-generate').addEventListener('click', function () {
        var chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789', p = '';
        var rnd = new Uint32Array(10); crypto.getRandomValues(rnd);
        for (var i = 0; i < 10; i++) { p += chars[rnd[i] % chars.length]; }
        pwd.value = p.slice(0, 8) + 'a7';
    });
    form.addEventListener('submit', function (e) {
        if (!needsLogin) { return; }
        var msg = '';
        if (!/^[A-Za-z0-9][A-Za-z0-9._@-]{2,49}$/.test(user.value.trim())) { msg = 'Username: 3–50 letters, numbers, dot, dash, underscore or @ — no spaces.'; }
        else if (pwd.value.length < min) { msg = 'The password must be at least ' + min + ' characters.'; }
        else if (!/[A-Za-z]/.test(pwd.value) || !/\\d/.test(pwd.value)) { msg = 'The password must contain at least one letter and one number.'; }
        if (msg) { e.preventDefault(); err.textContent = msg; err.classList.remove('d-none'); }
    });
})();
JS);
