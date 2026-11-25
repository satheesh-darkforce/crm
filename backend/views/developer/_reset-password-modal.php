<?php
/**
 * Reset password popup for an employee's login. Open it with a button carrying
 * data-bs-toggle="modal" data-bs-target="#resetModal" data-id="<developer id>" data-name="…" data-username="…".
 *
 * @var \yii\web\View $this
 * @var string $return  'index' | 'view' — where to come back after saving
 */

use backend\models\User;
use yii\bootstrap5\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$min = User::PASSWORD_MIN;
?>
<div class="modal fade" id="resetModal" tabindex="-1" aria-labelledby="resetModalTitle" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" id="resetForm" action="" novalidate>
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                <input type="hidden" name="return" value="<?= Html::encode($return ?? 'index') ?>">
                <div class="modal-header">
                    <h5 class="modal-title" id="resetModalTitle"><i class="fas fa-key me-2 text-primary"></i>Reset password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">For <strong id="resetName"></strong> · username <code id="resetUsername"></code></p>
                    <label class="form-label" for="reset-new">New password</label>
                    <div class="input-group input-group-sm mb-1">
                        <input type="password" name="new_password" id="reset-new" class="form-control form-control-sm" minlength="<?= $min ?>" autocomplete="new-password" required>
                        <button type="button" class="btn btn-outline-secondary" id="reset-toggle" title="Show / hide" aria-label="Show password"><i class="fas fa-eye"></i></button>
                        <button type="button" class="btn btn-outline-secondary" id="reset-generate" title="Generate a password" aria-label="Generate a password"><i class="fas fa-wand-magic-sparkles"></i> Generate</button>
                    </div>
                    <div class="form-text mb-3">At least <?= $min ?> characters with a letter and a number.</div>
                    <label class="form-label" for="reset-confirm">Repeat new password</label>
                    <input type="password" name="confirm_password" id="reset-confirm" class="form-control form-control-sm mb-3" autocomplete="new-password" required>
                    <div class="form-check">
                        <input type="hidden" name="force_change" value="0">
                        <input class="form-check-input" type="checkbox" name="force_change" value="1" id="reset-force" checked>
                        <label class="form-check-label" for="reset-force">Ask them to choose their own password at the next login</label>
                    </div>
                    <div class="alert alert-danger py-2 small mt-3 mb-0 d-none" id="reset-error" role="alert"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-check me-1"></i>Reset password</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php
$urlTpl = Json::htmlEncode(Url::to(['/developer/reset-password', 'id' => '__ID__']));
$this->registerJs(<<<JS
(function () {
    var modal = document.getElementById('resetModal');
    if (!modal) { return; }
    var form = document.getElementById('resetForm'), pwd = document.getElementById('reset-new'), rep = document.getElementById('reset-confirm');
    var err = document.getElementById('reset-error'), min = {$min};
    modal.addEventListener('show.bs.modal', function (e) {
        var b = e.relatedTarget;
        form.action = {$urlTpl}.replace('__ID__', encodeURIComponent(b.getAttribute('data-id')));
        document.getElementById('resetName').textContent = b.getAttribute('data-name') || '';
        document.getElementById('resetUsername').textContent = b.getAttribute('data-username') || '';
        pwd.value = rep.value = ''; pwd.type = rep.type = 'password'; err.classList.add('d-none');
    });
    modal.addEventListener('shown.bs.modal', function () { pwd.focus(); });
    document.getElementById('reset-toggle').addEventListener('click', function () {
        var show = pwd.type === 'password'; pwd.type = rep.type = show ? 'text' : 'password';
        this.querySelector('i').className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
    });
    document.getElementById('reset-generate').addEventListener('click', function () {
        var L = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ', D = '23456789', A = L + D, r = new Uint32Array(10), p;
        do { crypto.getRandomValues(r); p = ''; for (var i = 0; i < 10; i++) { p += A[r[i] % A.length]; } } while (!/[A-Za-z]/.test(p) || !/\\d/.test(p));
        pwd.value = rep.value = p; pwd.type = rep.type = 'text';
        document.querySelector('#reset-toggle i').className = 'fas fa-eye-slash';
        pwd.select();
    });
    form.addEventListener('submit', function (e) {
        var p = pwd.value, msg = '';
        if (p.length < min) { msg = 'The password must be at least ' + min + ' characters.'; }
        else if (!/[A-Za-z]/.test(p) || !/\\d/.test(p)) { msg = 'The password must contain at least one letter and one number.'; }
        else if (p !== rep.value) { msg = 'The passwords do not match.'; }
        if (msg) { e.preventDefault(); err.textContent = msg; err.classList.remove('d-none'); }
    });
})();
JS);
