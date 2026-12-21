<?php
/**
 * Settings → Company Settings: company profile, logo / letterhead, email (SMTP).
 *
 * @var yii\web\View $this
 * @var string[]     $errors
 * @var string       $tab     company | branding | email
 * @var array|null   $post    submitted values when re-showing the form after an error
 */

use backend\components\Company;
use backend\components\Settings;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Company Settings';
$tab = in_array($tab, ['company', 'branding', 'email', 'whatsapp', 'dashboard', 'forms'], true) ? $tab : 'company';

// Current value: what was just typed (after an error), else the effective setting.
$val = static function (string $key, string $companyField = null) use ($post) {
    $field = str_replace('.', '_', $key);
    if ($post !== null) {
        return (string)($post[$field] ?? '');
    }
    return $companyField !== null ? Company::get($companyField) : (string)Settings::get($key, '');
};
$input = static function (string $key, string $label, array $opt = []) use ($val) {
    $id   = 's-' . str_replace('.', '-', $key);
    $html = '<label class="form-label" for="' . $id . '">' . $label . (!empty($opt['required']) ? ' <span class="text-danger">*</span>' : '') . '</label>';
    $html .= Html::input($opt['type'] ?? 'text', 'S[' . str_replace('.', '_', $key) . ']', $val($key, $opt['company'] ?? null), [
        'id' => $id, 'class' => 'form-control form-control-sm' . (!empty($opt['mono']) ? ' font-monospace' : ''),
        'placeholder' => $opt['placeholder'] ?? '', 'maxlength' => $opt['max'] ?? 255,
        'required' => !empty($opt['required']), 'autocomplete' => $opt['autocomplete'] ?? 'off',
    ]);
    if (!empty($opt['hint'])) {
        $html .= '<div class="form-text">' . $opt['hint'] . '</div>';
    }
    return $html;
};

$smtpOn      = Settings::get('smtp.host') !== null;
$hasPassword = Settings::has('smtp.password');
$logoUrl     = Company::logoUrl();
$letterhead  = Company::letterhead();
$encryption  = $post !== null ? ($post['smtp_encryption'] ?? 'tls') : (string)Settings::get('smtp.encryption', 'tls');
$waOn        = \backend\components\WhatsApp::isConfigured();
$waHasToken  = Settings::has('wa.accessToken');
$waHasSecret = Settings::has('wa.appSecret');
$waWebhook   = Url::to(['/whatsapp-webhook/index'], true);
$showSetup   = $post !== null ? !empty($post['dashboard_setupChecklist']) : Settings::get('dashboard.setupChecklist') === '1';
$waIsLocal   = (bool)preg_match('#^https?://(localhost|127\.|192\.168\.|10\.)#', $waWebhook);
?>
<style>
.cs-tabs .nav-link{font-size:.88rem;font-weight:500;color:var(--app-text-muted)}
.cs-tabs .nav-link.active{color:var(--app-accent);font-weight:600}
.cs-card{background:#fff;border:1px solid var(--app-border);border-radius:12px;box-shadow:var(--app-shadow)}
.cs-section{font-size:.72rem;text-transform:uppercase;letter-spacing:.07em;color:var(--app-text-muted);font-weight:700;margin:1.25rem 0 .6rem}
.cs-section:first-child{margin-top:0}
.cs-switch{border:1px solid var(--app-border);border-radius:10px;padding:.65rem .85rem;background:#fcfcfd}
.cs-switch .form-check-label{font-weight:500}
.cs-img{border:1px dashed var(--app-border);border-radius:10px;background:#f8fafc;display:flex;align-items:center;justify-content:center;padding:1rem;min-height:120px}
.cs-img img{max-height:90px;max-width:100%}
.cs-status{display:inline-flex;align-items:center;gap:.4rem;font-size:.78rem;font-weight:600;padding:.2rem .65rem;border-radius:999px}
.cs-status.on{background:#dcfce7;color:#15803d}
.cs-status.off{background:#fef3c7;color:#b45309}
.cs-steps{font-size:.82rem;color:var(--app-text-muted);padding-left:1.1rem;margin:0}
.cs-steps li{margin-bottom:.25rem}
</style>

<div class="ui-page settings-company">
    <div class="ui-head">
        <div>
            <h1>Company Settings</h1>
            <div class="ui-sub">Used on invoices, quotations, PDFs, the login page and outgoing email.</div>
        </div>
    </div>

    <?php if ($errors): ?>
    <div class="alert alert-danger py-2">
        <div class="fw-semibold mb-1">Please fix these and save again:</div>
        <ul class="mb-0 ps-3 small"><?php foreach ($errors as $e): ?><li><?= Html::encode($e) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>

    <ul class="nav nav-tabs cs-tabs mb-3" role="tablist">
        <?php foreach (['company' => ['fas fa-building', 'Company details'], 'branding' => ['fas fa-image', 'Logo & letterhead'], 'email' => ['fas fa-envelope', 'Email (SMTP)'], 'whatsapp' => ['fab fa-whatsapp', 'WhatsApp'], 'dashboard' => ['fas fa-chart-pie', 'Dashboard'], 'forms' => ['fas fa-list-check', 'Form fields']] as $key => [$icon, $label]): ?>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $tab === $key ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#cs-<?= $key ?>" type="button" role="tab" data-tab="<?= $key ?>">
                <i class="<?= $icon ?> me-1"></i><?= $label ?>
                <?php if ($key === 'email'): ?><span class="cs-status <?= $smtpOn ? 'on' : 'off' ?> ms-1"><?= $smtpOn ? 'On' : 'Off' ?></span><?php endif; ?>
                <?php if ($key === 'whatsapp'): ?><span class="cs-status <?= $waOn ? 'on' : 'off' ?> ms-1"><?= $waOn ? 'On' : 'Off' ?></span><?php endif; ?>
            </button>
        </li>
        <?php endforeach; ?>
    </ul>

    <form method="post" enctype="multipart/form-data" action="<?= Url::to(['company']) ?>" id="cs-form">
        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
        <input type="hidden" name="tab" id="cs-tab" value="<?= Html::encode($tab) ?>">

        <div class="tab-content">
            <!-- Company details -->
            <div class="tab-pane fade <?= $tab === 'company' ? 'show active' : '' ?>" id="cs-company" role="tabpanel">
                <div class="cs-card p-3 p-md-4" style="max-width:900px">
                    <div class="cs-section">Identity</div>
                    <div class="row g-3">
                        <div class="col-md-6"><?= $input('company.name', 'Company name', ['company' => 'name', 'required' => true, 'hint' => 'Shown in the sidebar, page titles and the login page.']) ?></div>
                        <div class="col-md-6"><?= $input('company.legalName', 'Legal / registered name', ['company' => 'legalName', 'hint' => 'Printed on invoices, e.g. "Green Divine Landscapes Pvt Ltd".']) ?></div>
                        <div class="col-12"><?= $input('company.tagline', 'Tagline', ['company' => 'tagline', 'placeholder' => 'e.g. Every space has a story']) ?></div>
                    </div>

                    <div class="cs-section">Tax</div>
                    <div class="row g-3">
                        <div class="col-md-5"><?= $input('company.gstin', 'GSTIN', ['company' => 'gstin', 'mono' => true, 'max' => 15, 'placeholder' => '29ABCDE1234F1Z5', 'hint' => 'Printed on every tax invoice.']) ?></div>
                        <div class="col-md-4"><?= $input('company.pan', 'PAN', ['company' => 'pan', 'mono' => true, 'max' => 10, 'placeholder' => 'ABCDE1234F']) ?></div>
                        <div class="col-md-3"><?= $input('company.stateCode', 'State code', ['company' => 'stateCode', 'mono' => true, 'max' => 2, 'placeholder' => '29', 'hint' => 'First 2 digits of the GSTIN.']) ?></div>
                    </div>

                    <div class="cs-section">Address &amp; contact</div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="s-company-address">Address</label>
                            <textarea name="S[company_address]" id="s-company-address" class="form-control form-control-sm" rows="2" maxlength="500"><?= Html::encode($val('company.address', 'address')) ?></textarea>
                        </div>
                        <div class="col-md-6"><?= $input('company.city', 'City', ['company' => 'city']) ?></div>
                        <div class="col-md-6"><?= $input('company.state', 'State', ['company' => 'state']) ?></div>
                        <div class="col-md-4"><?= $input('company.phone', 'Phone', ['company' => 'phone', 'type' => 'tel', 'placeholder' => '+91 98765 43210']) ?></div>
                        <div class="col-md-4"><?= $input('company.email', 'Company email', ['company' => 'email', 'type' => 'email', 'placeholder' => 'info@yourcompany.com']) ?></div>
                        <div class="col-md-4"><?= $input('company.website', 'Website', ['company' => 'website', 'placeholder' => 'www.yourcompany.com']) ?></div>
                    </div>

                </div>
            </div>

            <!-- Dashboard: checklist and charts -->
            <div class="tab-pane fade <?= $tab === 'dashboard' ? 'show active' : '' ?>" id="cs-dashboard" role="tabpanel">
                <div class="cs-card p-3 p-md-4" style="max-width:900px">
                    <div class="cs-section">Setup checklist</div>
                    <input type="hidden" name="S[dashboard_setupChecklist]" value="0">
                    <div class="cs-switch">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="S[dashboard_setupChecklist]" value="1" id="s-dashboard-setupChecklist" <?= $showSetup ? 'checked' : '' ?>>
                            <label class="form-check-label" for="s-dashboard-setupChecklist">&ldquo;Finish setting up&rdquo; checklist</label>
                        </div>
                        <div class="form-text mt-0">Lists missing details (bank account, GSTIN, company email) for admins. Off by default.</div>
                    </div>

                    <div class="d-flex justify-content-between align-items-end mt-4 mb-1">
                        <div class="cs-section m-0">Charts</div>
                        <div class="small">
                            <a href="#" data-charts-all="1">Turn all on</a> · <a href="#" data-charts-all="0">Turn all off</a>
                        </div>
                    </div>
                    <div class="form-text mt-0 mb-2">Each chart shows only to users who may open the module behind it.</div>
                    <div class="row g-2">
                        <?php foreach (\backend\components\GdCharts::CHARTS as $ck => [$cTitle, $cText]):
                            $field = 'dashboard_chart_' . $ck;
                            $on = $post !== null ? !empty($post[$field]) : \backend\components\GdCharts::enabled($ck); ?>
                        <div class="col-md-6">
                            <div class="cs-switch h-100">
                                <input type="hidden" name="S[<?= $field ?>]" value="0">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" name="S[<?= $field ?>]" value="1" id="s-<?= $field ?>" data-chart-switch <?= $on ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="s-<?= $field ?>"><?= Html::encode($cTitle) ?></label>
                                </div>
                                <div class="form-text mt-0"><?= Html::encode($cText) ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Form fields: show / hide / required per form -->
            <?= $this->render('_form-fields', ['tab' => $tab, 'post' => $post]) ?>

            <!-- Logo & letterhead -->
            <div class="tab-pane fade <?= $tab === 'branding' ? 'show active' : '' ?>" id="cs-branding" role="tabpanel">
                <div class="row g-3" style="max-width:900px">
                    <div class="col-md-6">
                        <div class="cs-card p-3 h-100">
                            <div class="fw-semibold mb-1">Logo</div>
                            <div class="small text-muted mb-2">Sidebar, login page, quotation and invoice PDFs.</div>
                            <div class="cs-img mb-2"><img id="cs-logo-preview" src="<?= Html::encode($logoUrl) ?>" alt="Current logo"></div>
                            <input type="file" name="logo" id="cs-logo" class="form-control form-control-sm" accept="image/png,image/jpeg" data-preview="cs-logo-preview">
                            <div class="form-text">PNG or JPG, up to 2 MB. A wide logo on a transparent or white background looks best.</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="cs-card p-3 h-100">
                            <div class="fw-semibold mb-1">Invoice letterhead</div>
                            <div class="small text-muted mb-2">Full-page background behind the printed invoice (logo + footer).</div>
                            <div class="cs-img mb-2"><img id="cs-letterhead-preview" src="<?= Html::encode(Yii::getAlias('@web/' . $letterhead)) ?>" alt="Current letterhead"></div>
                            <input type="file" name="letterhead" id="cs-letterhead" class="form-control form-control-sm" accept="image/png,image/jpeg" data-preview="cs-letterhead-preview">
                            <div class="form-text">PNG or JPG, A4 portrait (about 1240 × 1754 px), up to 2 MB.</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="cs-card p-3 h-100">
                            <div class="fw-semibold mb-1">Signature / stamp</div>
                            <div class="small text-muted mb-2">Printed above &ldquo;Authorised signatory&rdquo; on quotation, invoice and proforma PDFs.</div>
                            <?php $sigRel = Company::get('signature'); ?>
                            <div class="cs-img mb-2"><img id="cs-signature-preview" src="<?= $sigRel !== '' ? Html::encode(Yii::getAlias('@web/' . ltrim($sigRel, '/'))) : '' ?>" alt="<?= $sigRel !== '' ? 'Current signature' : 'No signature yet' ?>"<?= $sigRel !== '' ? '' : ' style="display:none"' ?>><?php if ($sigRel === ''): ?><span class="small text-muted">No signature yet</span><?php endif; ?></div>
                            <input type="file" name="signature" id="cs-signature" class="form-control form-control-sm" accept="image/png,image/jpeg" data-preview="cs-signature-preview">
                            <div class="form-text">PNG or JPG, up to 2 MB — a stamp or signature on a white or transparent background.</div>
                            <?php if ($sigRel !== ''): ?>
                            <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="S[signature_clear]" value="1" id="cs-signature-clear"><label class="form-check-label small" for="cs-signature-clear">Remove the signature from PDFs</label></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Email (SMTP) -->
            <div class="tab-pane fade <?= $tab === 'email' ? 'show active' : '' ?>" id="cs-email" role="tabpanel">
                <div class="row g-3" style="max-width:1100px">
                    <div class="col-lg-7">
                        <div class="cs-card p-3 p-md-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="fw-semibold">Outgoing mail server</div>
                                <span class="cs-status <?= $smtpOn ? 'on' : 'off' ?>"><i class="fas fa-circle" style="font-size:.5rem"></i><?= $smtpOn ? 'Sending real email' : 'Not set — emails are only saved on the server' ?></span>
                            </div>
                            <div class="mb-3">
                                <span class="small text-muted me-2">Quick fill:</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary js-smtp-preset" data-host="smtp.gmail.com" data-port="587" data-enc="tls">Gmail / Google Workspace</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary js-smtp-preset" data-host="smtp.office365.com" data-port="587" data-enc="tls">Outlook / Microsoft 365</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary js-smtp-preset" data-host="smtp.zoho.in" data-port="465" data-enc="ssl">Zoho Mail</button>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6"><?= $input('smtp.host', 'SMTP server', ['placeholder' => 'smtp.gmail.com', 'mono' => true]) ?></div>
                                <div class="col-md-3"><?= $input('smtp.port', 'Port', ['placeholder' => '587', 'mono' => true, 'max' => 5]) ?></div>
                                <div class="col-md-3">
                                    <label class="form-label" for="s-smtp-encryption">Security</label>
                                    <select name="S[smtp_encryption]" id="s-smtp-encryption" class="form-select form-select-sm">
                                        <option value="tls" <?= $encryption !== 'ssl' ? 'selected' : '' ?>>TLS (587)</option>
                                        <option value="ssl" <?= $encryption === 'ssl' ? 'selected' : '' ?>>SSL (465)</option>
                                    </select>
                                </div>
                                <div class="col-md-6"><?= $input('smtp.username', 'Username', ['type' => 'email', 'placeholder' => 'info@yourcompany.com', 'hint' => 'Usually the full email address.']) ?></div>
                                <div class="col-md-6">
                                    <label class="form-label" for="s-smtp-password">App password</label>
                                    <div class="input-group input-group-sm">
                                        <input type="password" name="S[smtp_password]" id="s-smtp-password" class="form-control form-control-sm font-monospace" autocomplete="new-password"
                                               placeholder="<?= $hasPassword ? '•••••••• saved' : '16-letter app password' ?>">
                                        <button type="button" class="btn btn-outline-secondary" id="s-smtp-password-toggle" title="Show / hide" aria-label="Show password"><i class="fas fa-eye"></i></button>
                                    </div>
                                    <div class="form-text"><?= $hasPassword ? '<i class="fas fa-lock text-success me-1"></i>A password is saved (stored encrypted).' : 'Stored encrypted. Spaces are removed automatically.' ?></div>
                                    <?php if ($hasPassword): ?>
                                    <div class="form-check mt-1">
                                        <input class="form-check-input" type="checkbox" name="S[smtp_password_clear]" value="1" id="s-smtp-password-clear">
                                        <label class="form-check-label small" for="s-smtp-password-clear">Remove the saved password</label>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6"><?= $input('smtp.fromEmail', 'Send from (email)', ['type' => 'email', 'placeholder' => 'Same as username', 'hint' => 'Leave blank to use the username.']) ?></div>
                                <div class="col-md-6"><?= $input('smtp.fromName', 'Send from (name)', ['placeholder' => Company::get('name'), 'hint' => 'Leave blank to use the company name.']) ?></div>
                            </div>
                            <div class="small text-muted mt-3"><i class="fas fa-circle-info me-1"></i>To stop sending real email, clear the SMTP server and save.</div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="cs-card p-3 mb-3">
                            <div class="fw-semibold mb-2"><i class="fab fa-google me-1"></i>Gmail app password — how to</div>
                            <ol class="cs-steps">
                                <li>Turn on <strong>2-Step Verification</strong> for the Google account.</li>
                                <li>Open <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">myaccount.google.com/apppasswords</a>.</li>
                                <li>Create a password named "CRM" and copy the 16 letters.</li>
                                <li>Paste it in <strong>App password</strong>, click <strong>Save settings</strong>, then send a test below.</li>
                            </ol>
                        </div>
                        <div class="cs-card p-3">
                            <div class="fw-semibold mb-2"><i class="fas fa-paper-plane me-1 text-primary"></i>Send a test email</div>
                            <div class="small text-muted mb-2">Uses the <em>saved</em> settings — save first.</div>
                            <div class="input-group input-group-sm">
                                <input type="email" id="cs-test-to" class="form-control form-control-sm" placeholder="you@example.com" value="<?= Html::encode(Company::get('email')) ?>">
                                <button type="button" class="btn btn-primary" id="cs-test-btn" <?= $smtpOn ? '' : 'disabled title="Save the SMTP server first"' ?>>Send test</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- WhatsApp (Cloud API) -->
            <div class="tab-pane fade <?= $tab === 'whatsapp' ? 'show active' : '' ?>" id="cs-whatsapp" role="tabpanel">
                <div class="row g-3" style="max-width:1100px">
                    <div class="col-lg-7">
                        <div class="cs-card p-3 p-md-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="fw-semibold"><i class="fab fa-whatsapp text-success me-1"></i>WhatsApp Business (Cloud API)</div>
                                <span class="cs-status <?= $waOn ? 'on' : 'off' ?>"><i class="fas fa-circle" style="font-size:.5rem"></i><?= $waOn ? 'Connected — chats open inside the CRM' : 'Not connected — WhatsApp opens in a new tab' ?></span>
                            </div>

                            <div class="cs-section">Your number</div>
                            <div class="row g-3">
                                <div class="col-md-6"><?= $input('wa.phoneNumberId', 'Phone Number ID', ['mono' => true, 'max' => 32, 'placeholder' => '123456789012345', 'hint' => 'WhatsApp → API Setup → "Phone number ID".']) ?></div>
                                <div class="col-md-6"><?= $input('wa.businessAccountId', 'WhatsApp Business Account ID', ['mono' => true, 'max' => 32, 'placeholder' => '102030405060708', 'hint' => 'Same page, "WhatsApp Business Account ID". Needed for templates.']) ?></div>
                                <div class="col-md-6"><?= $input('wa.displayNumber', 'Business number (for display)', ['type' => 'tel', 'max' => 20, 'placeholder' => '+91 98765 43210']) ?></div>
                                <div class="col-md-3"><?= $input('wa.countryCode', 'Default country code', ['mono' => true, 'max' => 4, 'placeholder' => '91', 'hint' => 'Added to 10-digit numbers.']) ?></div>
                                <div class="col-md-3"><?= $input('wa.apiVersion', 'API version', ['mono' => true, 'max' => 8, 'placeholder' => \backend\components\WhatsApp::DEFAULT_API_VERSION]) ?></div>
                            </div>

                            <div class="cs-section">Keys (stored encrypted)</div>
                            <div class="row g-3">
                                <?php foreach (['wa_accessToken' => ['Permanent access token', $waHasToken, 'EAAG… (System User token)'], 'wa_appSecret' => ['App secret', $waHasSecret, 'App → Settings → Basic → App secret']] as $field => [$label, $has, $ph]): ?>
                                <div class="col-12">
                                    <label class="form-label" for="s-<?= $field ?>"><?= $label ?></label>
                                    <div class="input-group input-group-sm">
                                        <input type="password" name="S[<?= $field ?>]" id="s-<?= $field ?>" class="form-control form-control-sm font-monospace js-secret" autocomplete="new-password"
                                               placeholder="<?= $has ? '•••••••• saved' : Html::encode($ph) ?>">
                                        <button type="button" class="btn btn-outline-secondary js-secret-toggle" data-target="s-<?= $field ?>" title="Show / hide" aria-label="Show <?= Html::encode(strtolower($label)) ?>"><i class="fas fa-eye"></i></button>
                                    </div>
                                    <div class="form-text"><?= $has ? '<i class="fas fa-lock text-success me-1"></i>Saved. Leave blank to keep it.' : 'Paste it here. It is never shown again after saving.' ?></div>
                                    <?php if ($has): ?>
                                    <div class="form-check mt-1">
                                        <input class="form-check-input" type="checkbox" name="S[<?= $field ?>_clear]" value="1" id="s-<?= $field ?>-clear">
                                        <label class="form-check-label small" for="s-<?= $field ?>-clear">Remove the saved <?= Html::encode(strtolower($label)) ?></label>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="cs-section">Webhook (to receive replies)</div>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label" for="s-wa-webhook">Callback URL</label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" id="s-wa-webhook" class="form-control form-control-sm font-monospace" value="<?= Html::encode($waWebhook) ?>" readonly>
                                        <button type="button" class="btn btn-outline-secondary js-copy" data-target="s-wa-webhook" title="Copy"><i class="fas fa-copy"></i></button>
                                    </div>
                                    <?php if ($waIsLocal): ?>
                                    <div class="form-text text-warning"><i class="fas fa-triangle-exclamation me-1"></i>This is your local computer. Meta can only reach the live server's https:// address — set the webhook from there.</div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-12"><?= $input('wa.verifyToken', 'Verify token', ['mono' => true, 'max' => 64, 'placeholder' => 'Created automatically when you save', 'hint' => 'Paste the same value in Meta when adding the webhook.']) ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="cs-card p-3 mb-3">
                            <div class="fw-semibold mb-2"><i class="fab fa-meta me-1 text-primary"></i>How to connect — step by step</div>
                            <ol class="cs-steps">
                                <li>Go to <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com/apps</a> → <strong>Create app</strong> → type <strong>Business</strong> → add the <strong>WhatsApp</strong> product. Link it to your Business portfolio.</li>
                                <li>In <strong>WhatsApp → API Setup</strong>, add your business phone number and verify it with the SMS / call code.</li>
                                <li>Copy the <strong>Phone number ID</strong> and <strong>WhatsApp Business Account ID</strong> into the fields here.</li>
                                <li><a href="https://business.facebook.com/settings/system-users" target="_blank" rel="noopener">Business settings → System users</a>: add an <em>Admin</em> system user, assign the app and the WhatsApp account, then <strong>Generate token</strong> with <code>whatsapp_business_messaging</code> and <code>whatsapp_business_management</code>, expiry <strong>Never</strong>. Paste it as the access token.</li>
                                <li><strong>App settings → Basic</strong>: copy the <strong>App secret</strong> here.</li>
                                <li>Click <strong>Save settings</strong>, then <strong>Test connection</strong> below.</li>
                                <li>On the live server: <strong>WhatsApp → Configuration → Webhook</strong> → paste the Callback URL and Verify token → <strong>Verify and save</strong> → subscribe to <strong>messages</strong>.</li>
                                <li>In <a href="https://business.facebook.com/wa/manage/message-templates/" target="_blank" rel="noopener">WhatsApp Manager → Message templates</a>, create templates (e.g. quotation sent, follow-up, installation scheduled). Approved ones appear in the chat automatically.</li>
                                <li>Add a payment method in WhatsApp Manager so business-started chats can be sent.</li>
                            </ol>
                        </div>
                        <div class="cs-card p-3">
                            <div class="fw-semibold mb-2"><i class="fas fa-plug me-1 text-success"></i>Test connection</div>
                            <div class="small text-muted mb-2">Checks the <em>saved</em> number and token with WhatsApp — save first.</div>
                            <button type="button" class="btn btn-success btn-sm" id="cs-wa-test-btn" <?= $waOn ? '' : 'disabled title="Save the Phone Number ID and token first"' ?>><i class="fab fa-whatsapp me-1"></i>Test connection</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3 mt-3">
            <button type="submit" class="btn btn-primary btn-sm px-4"><i class="fas fa-check me-1"></i>Save settings</button>
            <span class="small text-muted">Empty fields fall back to the defaults in the config file.</span>
        </div>
    </form>

    <form method="post" action="<?= Url::to(['test-email']) ?>" id="cs-test-form" class="d-none">
        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
        <input type="hidden" name="to" id="cs-test-to-hidden">
    </form>
    <form method="post" action="<?= Url::to(['test-whatsapp']) ?>" id="cs-wa-test-form" class="d-none">
        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
    </form>
</div>
<?php
$this->registerJs(<<<'JS'
(function () {
    // Remember the open tab so Save returns to it.
    document.querySelectorAll('.cs-tabs [data-tab]').forEach(function (b) {
        b.addEventListener('shown.bs.tab', function () { document.getElementById('cs-tab').value = b.dataset.tab; });
    });
    // Dashboard tab: switch every chart on or off at once (saved with Save settings).
    document.querySelectorAll('[data-charts-all]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            document.querySelectorAll('[data-chart-switch]').forEach(function (s) { s.checked = a.dataset.chartsAll === '1'; });
        });
    });
    // Live preview of a chosen logo / letterhead.
    document.querySelectorAll('input[type=file][data-preview]').forEach(function (inp) {
        inp.addEventListener('change', function () {
            var f = inp.files && inp.files[0], img = document.getElementById(inp.dataset.preview);
            if (f && img && /^image\/(png|jpeg)$/.test(f.type)) { img.src = URL.createObjectURL(f); img.style.display = ''; }
        });
    });
    // WhatsApp: show / hide a key, copy the webhook URL, test the saved connection.
    document.querySelectorAll('.js-secret-toggle').forEach(function (b) {
        b.addEventListener('click', function () {
            var inp = document.getElementById(b.dataset.target);
            inp.type = inp.type === 'password' ? 'text' : 'password';
        });
    });
    document.querySelectorAll('.js-copy').forEach(function (b) {
        b.addEventListener('click', function () {
            var inp = document.getElementById(b.dataset.target);
            inp.select();
            (navigator.clipboard ? navigator.clipboard.writeText(inp.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
            b.innerHTML = '<i class="fas fa-check"></i>';
            setTimeout(function () { b.innerHTML = '<i class="fas fa-copy"></i>'; }, 1500);
        });
    });
    var waTest = document.getElementById('cs-wa-test-btn');
    waTest && waTest.addEventListener('click', function () {
        waTest.disabled = true;
        waTest.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Testing…';
        document.getElementById('cs-wa-test-form').submit();
    });
    // Provider presets.
    document.querySelectorAll('.js-smtp-preset').forEach(function (b) {
        b.addEventListener('click', function () {
            document.getElementById('s-smtp-host').value = b.dataset.host;
            document.getElementById('s-smtp-port').value = b.dataset.port;
            document.getElementById('s-smtp-encryption').value = b.dataset.enc;
        });
    });
    var enc = document.getElementById('s-smtp-encryption'), port = document.getElementById('s-smtp-port');
    enc && enc.addEventListener('change', function () {
        if (port.value === '' || port.value === '587' || port.value === '465') { port.value = enc.value === 'ssl' ? '465' : '587'; }
    });
    var pw = document.getElementById('s-smtp-password'), tg = document.getElementById('s-smtp-password-toggle');
    tg && tg.addEventListener('click', function () {
        var show = pw.type === 'password';
        pw.type = show ? 'text' : 'password';
        tg.innerHTML = show ? '<i class="fas fa-eye-slash"></i>' : '<i class="fas fa-eye"></i>';
    });
    // Test email posts its own small form.
    var tb = document.getElementById('cs-test-btn');
    tb && tb.addEventListener('click', function () {
        document.getElementById('cs-test-to-hidden').value = document.getElementById('cs-test-to').value;
        tb.disabled = true; tb.textContent = 'Sending…';
        document.getElementById('cs-test-form').submit();
    });
})();
JS);
