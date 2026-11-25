<?php
/** @var \yii\web\View $this */
/** @var string|null $error */
/** @var bool $forced   an admin set this password — the user must choose their own */
/** @var string $username */

use yii\bootstrap5\Html;

$this->title = 'Change Password';
?>
<div class="row justify-content-center mt-4">
    <div class="col-md-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3">
                <h5 class="mb-0 fw-semibold">Change Password</h5>
            </div>
            <div class="card-body">
                <?php if (!empty($forced)): ?>
                    <div class="alert alert-warning"><i class="fas fa-shield-halved me-1"></i> Your password was set by an administrator. Choose your own password to continue.</div>
                <?php endif; ?>
                <p class="small text-muted mb-3">Signed in as <strong><?= Html::encode($username ?? '') ?></strong></p>
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= Html::encode($error) ?></div>
                <?php endif; ?>

                <form method="post" action="" id="change-password-form" novalidate>
                    <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                    <div class="mb-3">
                        <label class="form-label">Current Password <span class="text-danger">*</span></label>
                        <input type="password" name="current_password" id="current_password" class="form-control form-control-sm" autofocus autocomplete="current-password">
                        <div class="invalid-feedback" id="err_current">Current password is required.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm has-validation">
                            <input type="password" name="new_password" id="new_password" class="form-control form-control-sm" minlength="<?= \backend\models\User::PASSWORD_MIN ?>" autocomplete="new-password">
                            <button type="button" class="btn btn-outline-secondary js-cp-toggle" aria-label="Show passwords" title="Show / hide"><i class="fas fa-eye"></i></button>
                            <div class="invalid-feedback" id="err_new">Use at least <?= \backend\models\User::PASSWORD_MIN ?> characters with a letter and a number.</div>
                        </div>
                        <div class="form-text">At least <?= \backend\models\User::PASSWORD_MIN ?> characters, with a letter and a number.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirm New Password <span class="text-danger">*</span></label>
                        <input type="password" name="confirm_password" id="confirm_password" class="form-control form-control-sm" autocomplete="new-password">
                        <div class="invalid-feedback" id="err_confirm">Passwords do not match.</div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm px-4">Update Password</button>
                        <?php if (!empty($forced)): ?>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.getElementById('logout-form').submit()">Sign out</button>
                        <?php else: ?>
                            <?= Html::a('Cancel', ['/site/index'], ['class' => 'btn btn-outline-secondary btn-sm']) ?>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$min = \backend\models\User::PASSWORD_MIN;
$this->registerJs(<<<JS
document.querySelectorAll('.js-cp-toggle').forEach(function (b) {
    b.addEventListener('click', function () {
        var show = document.getElementById('new_password').type === 'password';
        ['current_password', 'new_password', 'confirm_password'].forEach(function (id) { document.getElementById(id).type = show ? 'text' : 'password'; });
        b.querySelector('i').className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
    });
});
document.getElementById('change-password-form').addEventListener('submit', function(e) {
    var cur = document.getElementById('current_password');
    var np  = document.getElementById('new_password');
    var cp  = document.getElementById('confirm_password');
    var valid = true;

    // Reset
    [cur, np, cp].forEach(function(el) { el.classList.remove('is-invalid'); });

    if (!cur.value.trim()) {
        cur.classList.add('is-invalid');
        document.getElementById('err_current').textContent = 'Current password is required.';
        valid = false;
    }
    if (!np.value || np.value.length < {$min} || !/[A-Za-z]/.test(np.value) || !/\d/.test(np.value)) {
        np.classList.add('is-invalid');
        document.getElementById('err_new').textContent = 'Use at least {$min} characters with a letter and a number.';
        valid = false;
    } else if (np.value === cur.value) {
        np.classList.add('is-invalid');
        document.getElementById('err_new').textContent = 'Choose a password different from the current one.';
        valid = false;
    }
    if (!cp.value || np.value !== cp.value) {
        cp.classList.add('is-invalid');
        document.getElementById('err_confirm').textContent = cp.value ? 'Passwords do not match.' : 'Please confirm your new password.';
        valid = false;
    }

    if (!valid) {
        e.preventDefault();
    }
});

// Clear errors on input
['current_password', 'new_password', 'confirm_password'].forEach(function(id) {
    document.getElementById(id).addEventListener('input', function() {
        this.classList.remove('is-invalid');
    });
});
JS);
?>
