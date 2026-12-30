<?php

// Where the CRM lives in the URL. On this PC it is the folder path; through the
// share link (Apache share entrance sets CRM_SHARE, see httpd-crm-share.conf) it is
// the root, so shared links read https://….trycloudflare.com/site/login.
// (After the pretty-URL rewrite Apache may pass it on as REDIRECT_CRM_SHARE.)
defined('CRM_BASE_URL') or define('CRM_BASE_URL', !empty($_SERVER['CRM_SHARE']) || !empty($_SERVER['REDIRECT_CRM_SHARE'])
    ? ''
    : '/newcrm');

// Override @web so asset URLs use the clean base path (without backend/web/)
Yii::setAlias('@web', CRM_BASE_URL);

// Html helper with safe text inputs for list values (see the file).
Yii::$classMap['yii\\helpers\\Html'] = __DIR__ . '/../components/overrides/Html.php';

// SECURITY: exported spreadsheets keep text such as "=HYPERLINK(…)" as text, never a formula.
\PhpOffice\PhpSpreadsheet\Cell\Cell::setValueBinder(new \backend\components\SafeValueBinder());
