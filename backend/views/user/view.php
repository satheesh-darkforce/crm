<?php
/** @var \yii\web\View $this */
/** @var \backend\models\User $model */

use yii\bootstrap5\Html;

$this->title = 'User: ' . $model->username;

// Linked profile — whichever record owns this login (admin, employee, client or developer).
$profile = null;
if ($a = $model->admin) {
    $profile = ['kind' => 'Admin', 'icon' => 'fa-user-shield', 'name' => trim($a->first_name . ' ' . $a->last_name), 'email' => null, 'phone' => null, 'url' => null];
} elseif ($e = $model->employee) {
    $profile = ['kind' => 'Employee', 'icon' => 'fa-id-badge', 'name' => $e->employee_name, 'email' => $e->email_id, 'phone' => $e->mobile, 'url' => ['employee/view', 'id' => $e->id]];
} elseif ($c = $model->client) {
    $profile = ['kind' => 'Client', 'icon' => 'fa-building', 'name' => $c->client_name ?: $c->company_name, 'email' => $c->email_id, 'phone' => $c->phone, 'url' => ['client/view', 'id' => $c->id]];
} elseif ($d = $model->developer) {
    $profile = ['kind' => 'Developer', 'icon' => 'fa-code', 'name' => $d->developer_name, 'email' => $d->official_email_id ?: $d->email_id, 'phone' => $d->mobile, 'url' => ['developer/view', 'id' => $d->id]];
}

$displayName = $profile['name'] ?? '' ?: $model->username;
$email       = $model->email_id ?: ($profile['email'] ?? null);

$initials = '';
foreach (preg_split('/[\s._@-]+/', trim($displayName)) as $word) {
    if ($word !== '' && mb_strlen($initials) < 2) {
        $initials .= mb_strtoupper(mb_substr($word, 0, 1));
    }
}

$active = (int)$model->status === \backend\models\User::STATUS_ACTIVE;

$typeStyle = [1 => 'uv-type-admin', 2 => 'uv-type-dev', 3 => 'uv-type-client', 4 => 'uv-type-sub'][(int)$model->usertype] ?? 'uv-type-dev';

// Password age
$pwChanged = $model->last_password_changed_date ? strtotime($model->last_password_changed_date) : null;
$pwAge     = $pwChanged ? (int)floor((time() - $pwChanged) / 86400) : null;
$pwAgeText = $pwAge === null ? 'Never recorded' : ($pwAge === 0 ? 'Today' : ($pwAge === 1 ? 'Yesterday' : $pwAge . ' days ago'));

// App / device sessions
$tokens       = $model->getCrmTokens()->orderBy(['created_at' => SORT_DESC])->limit(10)->all();
$activeTokens = $model->getCrmTokens()->andWhere(['status' => 1])->count();
$deviceNames  = [1 => ['iOS', 'fa-apple'], 2 => ['Android', 'fa-android'], 3 => ['Web', 'fa-globe']];
?>
<style>
.uv-hero{background:#fff;border:1px solid var(--app-border);border-radius:14px;overflow:hidden;box-shadow:var(--app-shadow);margin-bottom:1rem}
.uv-cover{height:84px;background:linear-gradient(120deg,var(--app-accent) 0%,#3b82f6 100%);position:relative}
.uv-cover::after{content:"";position:absolute;inset:0;background-image:radial-gradient(rgba(255,255,255,.14) 1px,transparent 1px);background-size:14px 14px}
.uv-hero-body{display:flex;align-items:flex-start;gap:1.1rem;padding:0 1.5rem 1.25rem;position:relative;flex-wrap:wrap}
.uv-avatar{width:84px;height:84px;border-radius:18px;background:var(--app-accent-soft);color:var(--app-accent);border:4px solid #fff;box-shadow:0 4px 14px rgba(15,23,42,.12);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:1.6rem;flex-shrink:0;margin-top:-42px}
.uv-id{flex:1;min-width:220px;padding-top:.8rem}
.uv-id h2{font-size:1.35rem;font-weight:700;color:var(--app-text-strong);margin:0 0 .2rem}
.uv-id .uv-handle{color:var(--app-text-muted);font-size:.88rem}
.uv-chips{display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.55rem}
.uv-chip{display:inline-flex;align-items:center;gap:.35rem;font-size:.74rem;font-weight:600;padding:.25rem .6rem;border-radius:999px;border:1px solid transparent}
.uv-chip .dot{width:7px;height:7px;border-radius:50%;background:currentColor}
.uv-on{background:#dcfce7;color:#15803d}
.uv-off{background:#fee2e2;color:#b91c1c}
.uv-type-admin{background:var(--app-accent-soft);color:var(--app-accent-hover)}
.uv-type-sub{background:#e0f2fe;color:#0369a1}
.uv-type-dev{background:#f1f5f9;color:#475569}
.uv-type-client{background:#fef3c7;color:#b45309}
.uv-warn{background:#fff7ed;color:#c2410c;border-color:#fed7aa}
.uv-actions{display:flex;gap:.5rem;align-items:center;padding-top:1rem}

.uv-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:1rem}
@media (max-width: 992px){.uv-grid{grid-template-columns:1fr}}
.uv-card{background:#fff;border:1px solid var(--app-border);border-radius:12px;box-shadow:var(--app-shadow);margin-bottom:1rem}
.uv-card-head{display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.85rem 1.1rem;border-bottom:1px solid var(--app-border-soft)}
.uv-card-head h3{font-size:.92rem;font-weight:600;color:var(--app-text-strong);margin:0;display:flex;align-items:center;gap:.5rem}
.uv-card-head h3 i{color:var(--app-accent);font-size:.85rem}
.uv-card-body{padding:1rem 1.1rem}

.uv-dl{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem 1.25rem;margin:0}
.uv-dl dt{font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;color:var(--app-text-muted);font-weight:600;margin-bottom:.2rem}
.uv-dl dd{margin:0;color:var(--app-text-strong);font-weight:500;word-break:break-word}
.uv-dl dd .muted{color:#94a3b8;font-weight:400}
.uv-dl dd a{color:var(--app-accent);text-decoration:none}
.uv-dl dd a:hover{text-decoration:underline}

.uv-sec-row{display:flex;align-items:center;gap:.85rem;padding:.75rem 0;border-bottom:1px dashed var(--app-border)}
.uv-sec-row:last-child{border-bottom:0;padding-bottom:0}
.uv-sec-row:first-child{padding-top:0}
.uv-sec-ic{width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:#f1f5f9;color:#475569}
.uv-sec-ic.ok{background:#dcfce7;color:#15803d}
.uv-sec-ic.warn{background:#fff7ed;color:#c2410c}
.uv-sec-txt{flex:1;min-width:0}
.uv-sec-txt .t{font-size:.86rem;font-weight:600;color:var(--app-text-strong)}
.uv-sec-txt .s{font-size:.78rem;color:var(--app-text-muted)}

.uv-profile{display:flex;align-items:center;gap:.85rem}
.uv-profile-ic{width:44px;height:44px;border-radius:11px;background:var(--app-accent-soft);color:var(--app-accent);display:flex;align-items:center;justify-content:center;font-size:1.05rem;flex-shrink:0}
.uv-empty{text-align:center;color:var(--app-text-muted);font-size:.85rem;padding:1.25rem .5rem}
.uv-empty i{display:block !important;font-size:1.4rem;color:#cbd5e1;margin-bottom:.4rem}
.uv-grid > div > .uv-card:last-child{margin-bottom:0}

.uv-devices{width:100%;font-size:.84rem;margin:0}
.uv-devices th{font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;color:var(--app-text-muted);font-weight:600;padding:.55rem 1.1rem;background:var(--app-head-bg);border-bottom:1px solid var(--app-border)}
.uv-devices td{padding:.6rem 1.1rem;border-bottom:1px solid var(--app-border-soft);color:var(--app-text)}
.uv-devices tr:last-child td{border-bottom:0}
</style>

<div class="ui-page user-view">
    <!-- Identity -->
    <div class="uv-hero">
        <div class="uv-cover"></div>
        <div class="uv-hero-body">
            <div class="uv-avatar"><?= Html::encode($initials) ?></div>
            <div class="uv-id">
                <h2><?= Html::encode($displayName) ?></h2>
                <div class="uv-handle"><i class="fas fa-at me-1"></i><?= Html::encode($model->username) ?></div>
                <div class="uv-chips">
                    <span class="uv-chip <?= $active ? 'uv-on' : 'uv-off' ?>"><span class="dot"></span><?= $active ? 'Active' : 'Inactive' ?></span>
                    <span class="uv-chip <?= $typeStyle ?>"><i class="fas fa-user-tag"></i><?= Html::encode($model->getTypeName()) ?></span>
                    <?php if ($model->force_password_change): ?>
                        <span class="uv-chip uv-warn"><i class="fas fa-triangle-exclamation"></i>Must change password</span>
                    <?php endif; ?>
                    <?php if ($model->is_tester): ?>
                        <span class="uv-chip uv-type-dev"><i class="fas fa-flask"></i>Tester</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="uv-actions">
                <?= Html::a('<i class="fas fa-key me-1"></i> Reset Password', ['reset-password', 'id' => $model->user_id], ['class' => 'btn btn-primary btn-sm', 'encode' => false]) ?>
                <div class="dropdown">
                    <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions">&#8942;</button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <?= Html::a($active ? '<i class="fas fa-ban me-2"></i>Disable account' : '<i class="fas fa-circle-check me-2"></i>Enable account', ['toggle-status', 'id' => $model->user_id], [
                                'class'  => 'dropdown-item ' . ($active ? 'text-danger' : 'text-success'),
                                'encode' => false,
                                'data'   => ['confirm' => ($active ? 'Disable' : 'Enable') . ' login for ' . $model->username . '?', 'method' => 'post'],
                            ]) ?>
                        </li>
                        <?php if (!empty($profile['url'])): ?>
                            <li><?= Html::a('<i class="fas fa-up-right-from-square me-2"></i>Open ' . strtolower($profile['kind']) . ' profile', $profile['url'], ['class' => 'dropdown-item', 'encode' => false]) ?></li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li><?= Html::a('<i class="fas fa-list me-2"></i>Back to users', ['index'], ['class' => 'dropdown-item', 'encode' => false]) ?></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="uv-grid">
        <div>
            <!-- Account details -->
            <div class="uv-card">
                <div class="uv-card-head"><h3><i class="fas fa-circle-user"></i> Account details</h3></div>
                <div class="uv-card-body">
                    <dl class="uv-dl">
                        <div><dt>User ID</dt><dd>#<?= (int)$model->user_id ?></dd></div>
                        <div><dt>Username</dt><dd><?= Html::encode($model->username) ?></dd></div>
                        <div><dt>Role</dt><dd><?= Html::encode($model->getTypeName()) ?></dd></div>
                        <div><dt>Status</dt><dd><?= $active ? 'Active — can sign in' : 'Inactive — sign-in blocked' ?></dd></div>
                        <div><dt>Email</dt><dd><?= $email ? Html::a(Html::encode($email), 'mailto:' . $email) : '<span class="muted">Not set</span>' ?></dd></div>
                        <div><dt>Phone</dt><dd><?= !empty($profile['phone']) ? Html::a(Html::encode($profile['phone']), 'tel:' . $profile['phone']) : '<span class="muted">Not set</span>' ?></dd></div>
                    </dl>
                </div>
            </div>

            <!-- Devices -->
            <div class="uv-card">
                <div class="uv-card-head">
                    <h3><i class="fas fa-mobile-screen"></i> App sessions</h3>
                    <span class="uv-chip <?= $activeTokens ? 'uv-on' : 'uv-type-dev' ?>"><?= (int)$activeTokens ?> active</span>
                </div>
                <?php if ($tokens): ?>
                    <div class="table-responsive">
                        <table class="uv-devices">
                            <thead><tr><th>Device</th><th>Signed in</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach ($tokens as $t): [$dName, $dIcon] = $deviceNames[(int)$t->device_type] ?? ['Unknown', 'fa-question']; ?>
                                <tr>
                                    <td><i class="fab <?= $dIcon ?> fa-fw me-1 text-secondary"></i><?= $dName ?></td>
                                    <td><?= $t->created_at ? Yii::$app->formatter->asDatetime($t->created_at, 'php:d M Y, h:i A') : '—' ?></td>
                                    <td><span class="uv-chip <?= $t->status ? 'uv-on' : 'uv-type-dev' ?>"><?= $t->status ? 'Active' : 'Signed out' ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="uv-empty"><i class="fas fa-mobile-screen-button"></i>No mobile app sign-ins for this account.</div>
                <?php endif; ?>
            </div>
        </div>

        <div>
            <!-- Linked profile -->
            <div class="uv-card">
                <div class="uv-card-head"><h3><i class="fas fa-link"></i> Linked profile</h3></div>
                <div class="uv-card-body">
                    <?php if ($profile): ?>
                        <div class="uv-profile">
                            <div class="uv-profile-ic"><i class="fas <?= $profile['icon'] ?>"></i></div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-semibold text-truncate"><?= Html::encode($profile['name']) ?></div>
                                <div class="small text-muted"><?= $profile['kind'] ?> record</div>
                            </div>
                            <?php if ($profile['url']): ?>
                                <?= Html::a('View', $profile['url'], ['class' => 'btn btn-outline-primary btn-sm']) ?>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="uv-empty"><i class="fas fa-link-slash"></i>This login is not linked to any profile.</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Security -->
            <div class="uv-card">
                <div class="uv-card-head"><h3><i class="fas fa-shield-halved"></i> Security</h3></div>
                <div class="uv-card-body">
                    <div class="uv-sec-row">
                        <div class="uv-sec-ic <?= $pwAge !== null && $pwAge <= 90 ? 'ok' : 'warn' ?>"><i class="fas fa-key"></i></div>
                        <div class="uv-sec-txt">
                            <div class="t">Password changed</div>
                            <div class="s"><?= $pwChanged ? Html::encode($pwAgeText) . ' · ' . date('d M Y', $pwChanged) : 'Never recorded' ?></div>
                        </div>
                    </div>
                    <div class="uv-sec-row">
                        <div class="uv-sec-ic <?= $model->force_password_change ? 'warn' : 'ok' ?>"><i class="fas fa-rotate"></i></div>
                        <div class="uv-sec-txt">
                            <div class="t">Change on next login</div>
                            <div class="s"><?= $model->force_password_change ? 'Yes — user must set a new password' : 'Not required' ?></div>
                        </div>
                    </div>
                    <div class="uv-sec-row">
                        <div class="uv-sec-ic <?= $active ? 'ok' : 'warn' ?>"><i class="fas fa-<?= $active ? 'unlock' : 'lock' ?>"></i></div>
                        <div class="uv-sec-txt">
                            <div class="t">Sign-in access</div>
                            <div class="s"><?= $active ? 'Allowed' : 'Blocked — account disabled' ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
