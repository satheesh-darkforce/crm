<?php

namespace backend\components;

use backend\models\BankDetail;
use backend\models\User;
use Yii;

/**
 * "Finish setting up" list for admins on the dashboard: things that make documents
 * or email go out wrong until someone fills them in. Each item is
 * ['icon', 'title', 'detail', 'url' (route array or null)].
 */
class SetupCheck
{
    /** Passwords too common to leave on an admin account. */
    private const WEAK_PASSWORDS = ['admin', 'admin123', 'Admin@123', 'password', '12345678', 'Password@123'];

    public static function issues(): array
    {
        $issues = [];

        $bank = BankDetail::find()->where(['status' => 1])->orderBy(['is_default' => SORT_DESC, 'id' => SORT_ASC])->one();
        if ($bank === null || $bank->isPlaceholder()) {
            $issues[] = ['fa-building-columns', 'Add your real bank account',
                'Invoices and quotations leave out the bank details until a real account number and IFSC are saved.',
                $bank ? ['/bank-detail/update', 'id' => $bank->id] : ['/bank-detail/index']];
        }
        if (Company::get('gstin') === '') {
            $issues[] = ['fa-file-invoice', 'Add your GSTIN',
                'Tax invoices go out without your GST number.', ['/settings/company', 'tab' => 'company']];
        }
        if (Company::get('email') === '') {
            $issues[] = ['fa-envelope', 'Add the company email',
                'Shown on invoices and quotations.', ['/settings/company', 'tab' => 'company']];
        }
        if (Yii::$app->mailer->useFileTransport ?? false) {
            $issues[] = ['fa-paper-plane', 'Turn on email sending',
                'Emails (e.g. "lead assigned to you") are only saved on the server. Add your email account and app password.', ['/settings/company', 'tab' => 'email']];
        }
        if (!extension_loaded('gd')) {
            $issues[] = ['fa-image', 'Enable images in PDFs',
                'The PHP GD extension is off, so the logo is missing from PDFs. Enable extension=gd in php.ini and restart the web server.', null];
        }
        foreach (User::find()->where(['usertype' => User::TYPE_ADMIN, 'status' => User::STATUS_ACTIVE])->all() as $admin) {
            foreach (self::WEAK_PASSWORDS as $weak) {
                if ($admin->validatePassword($weak)) {
                    $issues[] = ['fa-key', 'Change the weak password on “' . $admin->username . '”',
                        'This admin account uses a well-known password. Choose a strong one under My Profile → Change Password.',
                        (int)$admin->user_id === (int)Yii::$app->user->id ? ['/site/change-password'] : ['/user/view', 'id' => $admin->user_id]];
                    break;
                }
            }
        }
        return $issues;
    }
}
