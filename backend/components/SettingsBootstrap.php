<?php

namespace backend\components;

use Yii;
use yii\base\BootstrapInterface;

/**
 * Applies Company Settings (Settings → Company Settings) on every request, before any
 * page runs, by layering them over backend/config/params.php:
 *
 *   company.*  → params['company'] (invoices, quotations, PDFs via Company::get())
 *                params['app.name'], params['login.*'] (sidebar brand, login page)
 *   smtp.*     → the mailer transport + params senderEmail / senderName
 *
 * Anything not set in the screen keeps its params.php value. If the settings table
 * can't be read (e.g. before the migration runs) the app carries on with params.php.
 */
class SettingsBootstrap implements BootstrapInterface
{
    /** Company Settings field => params['company'] key */
    public const COMPANY_FIELDS = [
        'company.name' => 'name', 'company.legalName' => 'legalName', 'company.tagline' => 'tagline',
        'company.address' => 'address', 'company.city' => 'city', 'company.state' => 'state',
        'company.stateCode' => 'stateCode', 'company.phone' => 'phone', 'company.email' => 'email',
        'company.website' => 'website', 'company.gstin' => 'gstin', 'company.pan' => 'pan',
        'company.logo' => 'logo', 'company.letterhead' => 'letterhead', 'company.signature' => 'signature',
    ];

    public function bootstrap($app): void
    {
        try {
            $saved = Settings::all();
        } catch (\Throwable $e) {
            Yii::warning('Company Settings not loaded: ' . $e->getMessage(), __METHOD__);
            return;
        }
        if (!$saved) {
            return;
        }

        $company = $app->params['company'] ?? [];
        foreach (self::COMPANY_FIELDS as $key => $field) {
            if (($v = Settings::get($key)) !== null) {
                $company[$field] = $v;
            }
        }
        $app->params['company'] = $company;

        if (!empty($company['name'])) {
            $app->params['app.name']          = $company['name'];
            $app->params['login.companyName'] = $company['name'];
        }
        if (Settings::get('company.tagline') !== null) {
            $app->params['login.tagline'] = $company['tagline'];
        }
        if (Settings::get('company.logo') !== null) {
            $app->params['login.logo'] = $company['logo'];
        }

        $this->applySmtp($app);
    }

    private function applySmtp($app): void
    {
        $host = Settings::get('smtp.host');
        if ($host === null) {
            return;   // keep the params-local.php mailer (file transport until SMTP is set)
        }
        $user = (string)Settings::get('smtp.username', '');
        $app->set('mailer', [
            'class'            => \yii\symfonymailer\Mailer::class,
            'viewPath'         => '@common/mail',
            'useFileTransport' => false,
            'transport'        => [
                'scheme'   => Settings::get('smtp.encryption', 'tls') === 'ssl' ? 'smtps' : 'smtp',
                'host'     => $host,
                'port'     => (int)Settings::get('smtp.port', '587'),
                'username' => $user,
                'password' => (string)Settings::get('smtp.password', ''),
            ],
        ]);
        $app->params['senderEmail'] = Settings::get('smtp.fromEmail') ?? ($user !== '' ? $user : ($app->params['senderEmail'] ?? 'noreply@example.com'));
        $app->params['senderName']  = Settings::get('smtp.fromName') ?? ($app->params['company']['name'] ?? 'CRM');
    }
}
