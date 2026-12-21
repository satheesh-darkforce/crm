<?php

namespace backend\controllers;

use backend\models\Developer;
use backend\models\MasterSetting;
use common\components\UserAccess;
use Yii;
use backend\components\Settings;
use yii\web\Response;
use yii\web\UploadedFile;

class SettingsController extends Controller
{
    // ─── General / Index ──────────────────────────────────────────────────────

    public function actionIndex(): string|Response
    {
        $model = MasterSetting::getInstance();

        if (Yii::$app->request->isPost && $model->load(Yii::$app->request->post())) {
            $model->updated_by   = Yii::$app->user->id;
            $model->updated_date = date('Y-m-d H:i:s');
            if ($model->save()) {
                Yii::$app->session->setFlash('success', 'General settings saved.');
                return $this->redirect(['index']);
            }
        }

        return $this->render('index', compact('model'));
    }

    // ─── Invoice Settings ─────────────────────────────────────────────────────

    public function actionInvoice(): string|Response
    {
        $model = MasterSetting::getInstance();

        if (Yii::$app->request->isPost && $model->load(Yii::$app->request->post())) {
            $model->updated_by   = Yii::$app->user->id;
            $model->updated_date = date('Y-m-d H:i:s');
            if ($model->save()) {
                Yii::$app->session->setFlash('success', 'Invoice settings updated.');
                return $this->redirect(['invoice']);
            }
        }

        return $this->render('invoice', compact('model'));
    }

    // ─── Accounts Portal ──────────────────────────────────────────────────────

    /**
     * Manage which developers have access to the accounts portal app.
     * Mirrors Yii1: access_permissions_new column in developer table (JSON array).
     */
    public function actionAccountsPortal(): string|Response
    {
        $developers = Developer::find()->where(['status' => 1])->orderBy('developer_name')->all();

        if (Yii::$app->request->isPost) {
            $post      = Yii::$app->request->post();
            $selected  = isset($post['portal_access']) ? (array)$post['portal_access'] : [];

            // Update every developer: grant or revoke portal access
            foreach ($developers as $dev) {
                $hasAccess = in_array($dev->id, $selected);
                if ($hasAccess) {
                    // Store a simple JSON array — compatible with Yii1 format
                    $dev->access_permissions_new = json_encode(['accounts_portal']);
                } else {
                    $dev->access_permissions_new = null;
                }
                $dev->save(false);
            }

            Yii::$app->session->setFlash('success', 'Accounts portal access updated.');
            return $this->redirect(['accounts-portal']);
        }

        return $this->render('accounts-portal', compact('developers'));
    }

    // ─── Access Menus ─────────────────────────────────────────────────────────

    /**
     * Manage route-level permissions for a developer.
     * Mirrors Yii1: access_permissions column (comma-separated route strings).
     */
    public function actionAccessMenus(): string|Response
    {
        $developers = Developer::find()->where(['status' => 1])->orderBy('developer_name')->all();
        $devId      = (int)Yii::$app->request->get('dev_id', 0);
        $selected   = null;

        if ($devId) {
            $selected = Developer::findOne(['id' => $devId, 'status' => 1]);
        }

        if (Yii::$app->request->isPost && $selected) {
            $routes = Yii::$app->request->post('routes', []);
            $selected->access_permissions = implode(',', array_filter($routes));
            $selected->save(false);
            Yii::$app->session->setFlash('success', 'Access permissions saved for ' . $selected->developer_name . '.');
            return $this->redirect(['access-menus', 'dev_id' => $devId]);
        }

        $allRoutes = $this->getAllAccessibleRoutes();
        if (!UserAccess::isAmcEnabled()) {
            unset($allRoutes['AMC']);
        }

        return $this->render('access-menus', compact('developers', 'selected', 'allRoutes'));
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    /**
     * Full list of named routes that can be granted to developers.
     * Grouped by module — sourced from Yii1 UserAccess::checkaccess() logic.
     */
    private function getAllAccessibleRoutes(): array
    {
        return [
            'Live Attendance' => [
                'attendance/live-all-data' => 'Show All Live Data',
                'attendance/live'          => 'Live Attendance',
            ],
            'CRM' => [
                'lead/index'                  => 'Manage Leads — List',
                'lead/create'                 => 'Leads — Create',
                'lead/view'                   => 'Leads — View',
                'lead/update'                 => 'Leads — Update',
                'lead/delete'                 => 'Leads — Delete',
                'lead/change-status'          => 'Leads — Change Lead Status',
                'lead/change-lead-status'     => 'Leads — Active / Inactive',
                'lead/my-leads'               => 'My Leads — List',
                'lead/assigned'               => 'Assigned Leads — List',
                'lead/converted'              => 'Converted Leads — List',
                'lead/dropped'                => 'Dropped Leads — List',
                'lead/add-to-client'          => 'Converted Leads — Add To Client',
                'lead-followers/index'        => 'Follow Ups — List',
                'lead-followers/create'       => 'Follow Ups — Create',
                'lead-followers/update'       => 'Follow Ups — Update',
                'lead-followers/view'         => 'Follow Ups — View',
                'lead-followers/view-attachments' => 'Follow Ups — Attachments',
                'lead/change-followup-status' => 'Follow Ups — Close',
                'lead/lead-master'            => 'Lead Master — List',
                'lead/lead-master-view'       => 'Lead Master — View',
                'lead/create-lead-master'     => 'Lead Master — Create',
                'lead/update-lead-master'     => 'Lead Master — Update',
                'lead/delete-lead-master'     => 'Lead Master — Delete',
                'lead/upload-lead'            => 'Lead Master — Upload',
                'lead/convert-to-lead'        => 'Lead Master — Convert to Lead',
                'client/index'       => 'Clients — List',
                'client/view'        => 'Clients — View',
            ],
            'Projects' => [
                'project/index'      => 'Projects — List',
                'project/view'       => 'Projects — View',
                'task/index'         => 'Tasks — List',
                'task/view'          => 'Tasks — View',
                'task/create'        => 'Tasks — Create',
                'task/update'        => 'Tasks — Update',
            ],
            'AMC' => [
                'amc/projects'      => 'AMC Projects — List',
                'amc/active'        => 'Active AMC — List',
                'amc/renew-list'    => 'Current Month Renew — List',
                'amc/ended'         => 'Ended AMC — List',
                'amc/view'          => 'AMC — View',
                'amc/start'         => 'AMC — Start / Create',
                'amc/update'        => 'AMC — Edit',
                'amc/renew'         => 'AMC — Renew',
                'amc/update-renew'  => 'AMC — Edit Renewal',
                'amc/end'           => 'AMC — End',
                'amc/remove'        => 'AMC — Remove from AMC',
            ],
            'Finance' => [
                'invoice/index'        => 'Invoices — List',
                'invoice/view'         => 'Invoices — View',
                'invoice/print'        => 'Invoices — Print',
                'invoice/download-pdf' => 'Invoices — Download PDF',
                'inward-invoice/index' => 'Inward Invoices — List',
                'vendor/index'         => 'Vendors — List',
                'bank-detail/index'    => 'Bank Details — List',
            ],
            'HR / Payroll' => [
                'employee/index'      => 'Employees — List',
                'payslip/index'       => 'Payslips — List',
                'payslip/view'        => 'Payslips — View',
                'attendance/index'    => 'Attendance — List',
                'leave/index'         => 'Leave Requests — List',
                'permission/index'    => 'Permission Requests — List',
                'permission/create'   => 'Permission Requests — Create',
                'permission/decide'   => 'Permission Requests — Approve/Reject',
            ],
            'Payroll Settings' => [
                'salary-allowance/deductions'     => 'Manage Deductions',
                'salary-allowance/earnings-split' => 'Earnings Split',
            ],
            'Assets' => [
                'asset/index'        => 'Assets — List',
                'asset/maintenance'  => 'Asset Maintenance',
                'asset/handover'     => 'Asset Handover',
            ],
            'Domains / IOT' => [
                'domain/index'       => 'Domains — List',
                'iot-product/index'  => 'IOT Products — List',
                'iot-product/issued' => 'IOT Issued',
            ],
            'Quotation' => [
                'quotation-dashboard/index'        => 'Quotation Dashboard',
                'client-quotation/index'           => 'Quotations — List',
                'client-quotation/create'          => 'Quotations — Create',
                'client-quotation/add-child'       => 'Quotations — Add Revision',
                'client-quotation/cancel'          => 'Quotations — Cancel',
            ],
            'DC (Delivery Challan)' => [
                'dc/index'                      => 'DC — List',
                'dc/create'                     => 'DC — Create',
                'dc/update'                     => 'DC — Update',
                'dc/cancel'                     => 'DC — Cancel',
                'dc/save-return'                => 'DC — Mark Returned',
                'delivery-product/index'        => 'DC Products — List',
                'delivery-product/create'       => 'DC Products — Create',
                'delivery-product/update'       => 'DC Products — Update',
                'delivery-product/delete'       => 'DC Products — Delete',
            ],
            'Inward DC' => [
                'dc/inward-index'   => 'Inward DC — List',
                'dc/create-inward'  => 'Inward DC — Create',
                'dc/inward-view'    => 'Inward DC — View',
                'dc/add-return'     => 'Inward DC — Add Return',
                'dc/update-return'  => 'Inward DC — Edit Return',
            ],
            'Purchase Order' => [
                'po-dashboard/index'   => 'PO Dashboard',
                'po/create'            => 'Add PO',
                'po/index'             => 'PO Listing',
            ],
        ];
    }

    // ─── Company Settings: company profile, logo, SMTP ───────────────────────

    /** Plain fields on the Company Settings screen (logo/letterhead and the app password are handled separately). */
    private const COMPANY_TEXT = ['company.name', 'company.legalName', 'company.tagline', 'company.address', 'company.city',
        'company.state', 'company.stateCode', 'company.phone', 'company.email', 'company.website', 'company.gstin', 'company.pan'];
    private const SMTP_TEXT    = ['smtp.host', 'smtp.port', 'smtp.encryption', 'smtp.username', 'smtp.fromEmail', 'smtp.fromName'];

    public function actionCompany(): string|Response
    {
        $errors = [];
        if (Yii::$app->request->isPost) {
            $post   = (array)Yii::$app->request->post('S', []);
            $values = [];
            foreach (array_merge(self::COMPANY_TEXT, self::SMTP_TEXT) as $key) {
                $values[$key] = trim((string)($post[str_replace('.', '_', $key)] ?? ''));
            }
            $values['company.gstin'] = strtoupper(str_replace(' ', '', $values['company.gstin']));
            $values['company.pan']   = strtoupper(str_replace(' ', '', $values['company.pan']));
            $errors = $this->validateCompany($values);
            // Dashboard: the admin "Finish setting up" checklist is hidden unless switched on.
            $values['dashboard.setupChecklist'] = !empty($post['dashboard_setupChecklist']) ? '1' : '0';
            // Dashboard charts: on unless switched off (only saved when the Dashboard tab was on the page).
            foreach (array_keys(\backend\components\GdCharts::CHARTS) as $chart) {
                if (array_key_exists('dashboard_chart_' . $chart, $post)) {
                    $values['dashboard.chart.' . $chart] = !empty($post['dashboard_chart_' . $chart]) ? '1' : '0';
                }
            }

            // Form fields: show / hide / required per field (Form fields tab).
            if (isset($post['ff']) && is_array($post['ff'])) {
                foreach (\backend\components\FormFields::forms() as $fk => $cfg) {
                    foreach ($cfg['fields'] as $attr => $f) {
                        $p = $post['ff'][$fk][$attr] ?? null;
                        if (!is_array($p)) {
                            continue;
                        }
                        $req = !empty($p['req']) && ($f['canRequire'] ?? true);
                        $values[\backend\components\FormFields::key($fk, $attr)] = empty($p['show'])
                            ? \backend\components\FormFields::HIDDEN
                            : ($req ? \backend\components\FormFields::REQUIRED : \backend\components\FormFields::SHOW);
                    }
                }
            }

            // App password: blank = keep the saved one; "remove" clears it.
            if (!empty($post['smtp_password_clear'])) {
                $values['smtp.password'] = '';
            } elseif (($pw = (string)($post['smtp_password'] ?? '')) !== '') {
                $values['smtp.password'] = str_replace(' ', '', $pw);   // Google shows app passwords in groups of 4
            }

            // WhatsApp (Cloud API): plain fields, then the two secrets (blank = keep the saved one).
            foreach (\backend\components\WhatsApp::TEXT_KEYS as $key) {
                $values[$key] = preg_replace('/\s+/', '', (string)($post[str_replace('.', '_', $key)] ?? ''));
            }
            if ($values['wa.verifyToken'] === '' && $values['wa.phoneNumberId'] !== '') {
                $values['wa.verifyToken'] = Yii::$app->security->generateRandomString(32);
            }
            $errors = array_merge($errors, $this->validateWhatsApp($values));
            foreach (['wa.accessToken' => 'wa_accessToken', 'wa.appSecret' => 'wa_appSecret'] as $key => $field) {
                if (!empty($post[$field . '_clear'])) {
                    $values[$key] = '';
                } elseif (($secret = preg_replace('/\s+/', '', (string)($post[$field] ?? ''))) !== '') {
                    $values[$key] = $secret;
                }
            }

            if (!empty($post['signature_clear'])) {
                $values['company.signature'] = '';   // remove the stamp from PDFs
            }
            foreach (['logo' => 'company.logo', 'letterhead' => 'company.letterhead', 'signature' => 'company.signature'] as $input => $key) {
                $file = UploadedFile::getInstanceByName($input);
                if ($file) {
                    $path = $this->saveCompanyImage($file, $input, $errors);
                    if ($path) { $values[$key] = $path; }
                }
            }

            if (!$errors) {
                // Empty fields fall back to params.php, so store them as "not set".
                Settings::set(array_map(fn($v) => $v === '' ? null : $v, $values));
                Yii::$app->session->setFlash('success', 'Company settings saved. Invoices, quotations, the login page and email now use them.');
                return $this->redirect(['company', 'tab' => Yii::$app->request->post('tab', 'company')]);
            }
        }

        return $this->render('company', [
            'errors' => $errors,
            'tab'    => (string)Yii::$app->request->get('tab', Yii::$app->request->post('tab', 'company')),
            'post'   => Yii::$app->request->isPost ? (array)Yii::$app->request->post('S', []) : null,
        ]);
    }

    /** Sends a test email with the saved SMTP settings and reports exactly what happened. */
    public function actionTestEmail(): Response
    {
        if (!Yii::$app->request->isPost) {
            return $this->redirect(['company', 'tab' => 'email']);
        }
        $to = trim((string)Yii::$app->request->post('to', ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Yii::$app->session->setFlash('error', 'Enter a valid email address to send the test to.');
            return $this->redirect(['company', 'tab' => 'email']);
        }
        if (Settings::get('smtp.host') === null) {
            Yii::$app->session->setFlash('error', 'Save the SMTP server details first, then send a test.');
            return $this->redirect(['company', 'tab' => 'email']);
        }
        try {
            $message = Yii::$app->mailer->compose()
                ->setFrom([Yii::$app->params['senderEmail'] => Yii::$app->params['senderName']])
                ->setTo($to)
                ->setSubject('Test email from ' . (Yii::$app->params['app.name'] ?? 'CRM'))
                ->setHtmlBody('<p>Your email settings work. Emails from the CRM will be sent from <b>'
                    . \yii\helpers\Html::encode(Yii::$app->params['senderEmail']) . '</b>.</p>');
            // Straight through the transport: Mailer::send() hides the reason and only
            // returns false, but here the admin needs to know what went wrong.
            Yii::$app->mailer->getTransport()->send($message->getSymfonyEmail());
            Yii::$app->session->setFlash('success', 'Test email sent to ' . $to . '. Check the inbox (and the spam folder).');
        } catch (\Throwable $e) {
            Yii::error('SMTP test failed: ' . $e->getMessage(), __METHOD__);
            Yii::$app->session->setFlash('error', 'Could not send: ' . $this->explainSmtpError($e->getMessage()));
        }
        return $this->redirect(['company', 'tab' => 'email']);
    }

    /** Checks the saved WhatsApp keys against WhatsApp and reports the result. */
    public function actionTestWhatsapp(): Response
    {
        if (Yii::$app->request->isPost) {
            [$ok, $msg] = \backend\components\WhatsApp::testConnection();
            Yii::$app->session->setFlash($ok ? 'success' : 'error', ($ok ? 'WhatsApp works. ' : 'WhatsApp test failed: ') . $msg);
        }
        return $this->redirect(['company', 'tab' => 'whatsapp']);
    }

    private function validateWhatsApp(array $v): array
    {
        $e = [];
        foreach (['wa.phoneNumberId' => 'Phone Number ID', 'wa.businessAccountId' => 'WhatsApp Business Account ID'] as $key => $label) {
            if ($v[$key] !== '' && !ctype_digit($v[$key])) { $e[] = "$label should contain only digits (copy it from WhatsApp → API Setup)."; }
        }
        if ($v['wa.apiVersion'] !== '' && !preg_match('/^v\d+\.\d+$/', $v['wa.apiVersion'])) { $e[] = 'API version looks like v21.0.'; }
        if ($v['wa.countryCode'] !== '' && !preg_match('/^\d{1,3}$/', ltrim($v['wa.countryCode'], '+'))) { $e[] = 'Default country code is 1–3 digits, e.g. 91.'; }
        if ($v['wa.verifyToken'] !== '' && !preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $v['wa.verifyToken'])) { $e[] = 'Webhook verify token: 8–64 letters, digits, - or _.'; }
        return $e;
    }

    private function validateCompany(array $v): array
    {
        $e = [];
        if ($v['company.name'] === '') { $e[] = 'Company name is required.'; }
        if ($v['company.gstin'] !== '' && !preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/', $v['company.gstin'])) {
            $e[] = 'GSTIN should be 15 characters, e.g. 29ABCDE1234F1Z5.';
        }
        if ($v['company.pan'] !== '' && !preg_match('/^[A-Z]{5}\d{4}[A-Z]$/', $v['company.pan'])) {
            $e[] = 'PAN should be 10 characters, e.g. ABCDE1234F.';
        }
        if ($v['company.stateCode'] !== '' && !preg_match('/^\d{2}$/', $v['company.stateCode'])) {
            $e[] = 'State code is 2 digits (Karnataka = 29).';
        }
        if ($v['company.gstin'] !== '' && $v['company.stateCode'] !== '' && substr($v['company.gstin'], 0, 2) !== $v['company.stateCode']) {
            $e[] = 'The GSTIN starts with ' . substr($v['company.gstin'], 0, 2) . ' but the state code is ' . $v['company.stateCode'] . ' — they should match.';
        }
        foreach (['company.email' => 'Company email', 'smtp.fromEmail' => 'From email'] as $k => $label) {
            if ($v[$k] !== '' && !filter_var($v[$k], FILTER_VALIDATE_EMAIL)) { $e[] = $label . ' is not a valid email address.'; }
        }
        if ($v['smtp.host'] !== '') {
            if (!preg_match('/^[A-Za-z0-9.-]+$/', $v['smtp.host'])) { $e[] = 'SMTP server should be a host name like smtp.gmail.com.'; }
            if (!ctype_digit($v['smtp.port']) || (int)$v['smtp.port'] < 1 || (int)$v['smtp.port'] > 65535) { $e[] = 'SMTP port should be a number (587 or 465).'; }
            if (!in_array($v['smtp.encryption'], ['tls', 'ssl'], true)) { $e[] = 'Choose TLS or SSL for the SMTP connection.'; }
            if ($v['smtp.username'] === '') { $e[] = 'SMTP username (usually the full email address) is required.'; }
        }
        return $e;
    }

    /** Saves a logo / letterhead upload under web/uploads/company; returns the web-relative path. */
    private function saveCompanyImage(UploadedFile $file, string $name, array &$errors): ?string
    {
        $ext = strtolower($file->extension);
        if (!in_array($ext, ['png', 'jpg', 'jpeg'], true)) {
            $errors[] = ucfirst($name) . ' must be a PNG or JPG image (they print reliably in PDFs).';
            return null;
        }
        if ($file->size > 2 * 1024 * 1024) {
            $errors[] = ucfirst($name) . ' must be 2 MB or smaller.';
            return null;
        }
        if (@getimagesize($file->tempName) === false) {
            $errors[] = ucfirst($name) . ' does not look like a valid image.';
            return null;
        }
        $dir = Yii::getAlias('@webroot/uploads/company');
        if (!is_dir($dir)) { mkdir($dir, 0775, true); }
        $fileName = $name . '-' . date('YmdHis') . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        if (!$file->saveAs($dir . '/' . $fileName)) {
            $errors[] = 'Could not save the ' . $name . '. Please try again.';
            return null;
        }
        return 'uploads/company/' . $fileName;
    }

    /** Turns common SMTP errors into plain advice. */
    private function explainSmtpError(string $msg): string
    {
        return \backend\components\Mailbox::explainError($msg);
    }
}
