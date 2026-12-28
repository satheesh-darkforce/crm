<?php

/**
 * Quotation PDF — cover page (page 1). Full-bleed: the controller starts this page
 * with no margins and no letterhead (writeQuotationCover); later pages keep them.
 *
 * @var backend\models\ClientQuotation $model
 * @var backend\models\ClientModel|null $client
 * @var backend\models\Developer|null   $developer
 * @var backend\models\Developer|null   $additionalDeveloper
 * @var string|null                    $company_name
 * @var int                            $preview   optional flag
 */

use backend\components\Company;
use yii\helpers\Html;

$displayDate        = !empty($model->quote_date) ? date('d M Y', strtotime($model->quote_date)) : date('d M Y');
$displayValidUntil  = !empty($model->valid_until) ? date('d M Y', strtotime($model->valid_until)) : '';
$displayQuoteNo     = trim((string) ($model->quote_no ?: '-'));
$client             = $client ?? ($model->client ?? null);
$displayCompany     = trim((string) ($company_name ?? ($client->company_name ?? $client->client_name ?? '-')));
$displayAddress     = trim((string) ($model->address ?: ($client->address ?? '')));
// Shipping / site address, only when it is not the billing address.
$shipAddress        = (method_exists($model, 'shipsElsewhere') && $model->shipsElsewhere()) ? trim((string) $model->shipping_address) : '';
$displaySubject     = trim((string) ($model->project_name ?? ''));
$displayContact     = trim((string) ($client->contact_person ?? ''));
$displayPhone       = trim((string) ($client->phone ?? ''));
$displayEmail       = trim((string) ($client->email_id ?? ''));

// Trial quotations may have no estimation cost — when blank (or zero) the
// Estimated value is omitted entirely from the document.
$rawCost            = trim((string) ($model->estimation_cost ?? ''));
$hasCost            = ($rawCost !== '' && is_numeric($rawCost) && (float) $rawCost > 0);
$displayCost        = $hasCost ? $rawCost : '-';

$formatIndianAmount = static function ($amount): string {
    $amount = trim(str_replace(',', '', (string) $amount));
    if ($amount === '' || !is_numeric($amount)) {
        return (string) $amount;
    }
    $sign = '';
    if (strpos($amount, '-') === 0) {
        $sign   = '-';
        $amount = substr($amount, 1);
    }
    [$integerPart, $decimalPart] = array_pad(explode('.', $amount, 2), 2, '');

    if (strlen($integerPart) > 3) {
        $lastThree = substr($integerPart, -3);
        $remaining = substr($integerPart, 0, -3);
        $groups    = [];
        while (strlen($remaining) > 2) {
            array_unshift($groups, substr($remaining, -2));
            $remaining = substr($remaining, 0, -2);
        }
        if ($remaining !== '') {
            array_unshift($groups, $remaining);
        }
        $integerPart = implode(',', $groups) . ',' . $lastThree;
    }
    return $sign . $integerPart . ($decimalPart !== '' ? '.' . $decimalPart : '');
};

if ($displayCost !== '-' && is_numeric((string) $displayCost)) {
    $displayCost = $formatIndianAmount($displayCost);
}

// "Prepared by" people: the submitter and the optional additional contact.
$people = [];
foreach ([$developer ?? null, $additionalDeveloper ?? null] as $dev) {
    $name   = trim((string) ($dev->developer_name ?? ''));
    $email  = trim((string) ($dev->official_email_id ?? $dev->email_id ?? ''));
    $mobile = trim((string) ($dev->official_mobile_no ?? $dev->mobile ?? ''));
    if ($name !== '' || $email !== '' || $mobile !== '') {
        $people[] = compact('name', 'email', 'mobile');
    }
}

$companyName  = Company::get('legalName');
$tagline      = Company::get('tagline');
$companyAddr  = Company::get('address');
$companyLine  = Company::contactLine('   ·   ');
$companyGst   = Company::get('gstin');
$logoPath     = Company::logoPath();
// mPDF needs GD for PNGs with transparency; fall back to a text wordmark without it.
$showLogo     = is_file($logoPath) && (extension_loaded('gd') || !preg_match('/\.png$/i', $logoPath));
?>

<style>
    /* Kept from the old template: mPDF carries body CSS into the items page that follows. */
    body {
        font-family: "Times New Roman", serif;
        color: #111;
        font-size: 12px;
        margin: 0;
    }

    .cv-band {
        background-color: #0f3d24;
        height: 100mm;
        padding: 16mm 18mm 0 18mm;
        font-family: sans-serif;
    }
    .cv-edge { background-color: #4caf6e; height: 2.2mm; }
    .cv-wordmark { color: #ffffff; font-size: 18pt; font-weight: bold; font-family: sans-serif; }
    .cv-doc-type { color: #a9d8b8; font-size: 8pt; letter-spacing: 2pt; text-align: right; font-family: sans-serif; }
    .cv-doc-no { color: #ffffff; font-size: 12pt; font-weight: bold; text-align: right; font-family: sans-serif; }
    .cv-kicker { color: #a9d8b8; font-size: 8.5pt; letter-spacing: 2pt; font-family: sans-serif; margin-top: 24mm; }
    .cv-title { color: #ffffff; font-size: 28pt; font-weight: bold; line-height: 1.15; font-family: sans-serif; margin-top: 3mm; }
    .cv-tagline { color: #cfe8d7; font-size: 10.5pt; font-style: italic; font-family: sans-serif; margin-top: 4mm; }

    .cv-body { padding: 13mm 18mm 0 18mm; font-family: sans-serif; }
    .cv-label { color: #6b7d72; font-size: 7pt; letter-spacing: 1.2pt; font-family: sans-serif; }
    .cv-value { color: #1c2b22; font-size: 11pt; font-weight: bold; font-family: sans-serif; }
    .cv-value-big { color: #0f7a2e; font-size: 15pt; font-weight: bold; font-family: sans-serif; }
    .cv-rule { border-top: 0.3mm solid #dfe8e2; margin: 9mm 0 8mm 0; }
    .cv-party-name { color: #0f3d24; font-size: 13pt; font-weight: bold; font-family: sans-serif; }
    .cv-text { color: #3d4f44; font-size: 9.5pt; line-height: 1.5; font-family: sans-serif; }
    .cv-strong { color: #1c2b22; font-weight: bold; }
    .cv-note {
        margin-top: 12mm;
        background-color: #f2f7f3;
        border-left: 1mm solid #4caf6e;
        padding: 5mm 6mm;
        color: #3d4f44;
        font-size: 9.5pt;
        line-height: 1.6;
        font-family: sans-serif;
    }

    .cv-foot {
        position: absolute;
        bottom: 0; left: 0;
        width: 210mm;
        background-color: #f2f7f3;
        border-top: 0.4mm solid #dfe8e2;
    }
    .cv-foot-cell { color: #4a5c51; font-size: 8pt; line-height: 1.5; font-family: sans-serif; vertical-align: middle; }
    .cv-foot-name { color: #0f3d24; font-size: 10pt; font-weight: bold; font-family: sans-serif; }
</style>

<div class="cv-band">
    <table width="100%" style="border-collapse:collapse;">
        <tr>
            <td style="width:60%; vertical-align:middle;">
                <?php if ($showLogo): ?>
                    <div style="background-color:#ffffff; padding:3mm 4mm; width:40mm; border-radius:2mm;"><img src="<?= Html::encode($logoPath) ?>" style="height:22mm;"></div>
                <?php else: ?>
                    <span class="cv-wordmark"><?= Html::encode($companyName) ?></span>
                <?php endif; ?>
            </td>
            <td style="width:40%; vertical-align:middle;">
                <div class="cv-doc-type">QUOTATION</div>
                <div class="cv-doc-no"><?= Html::encode($displayQuoteNo) ?></div>
            </td>
        </tr>
    </table>

    <div class="cv-kicker">PROJECT PROPOSAL</div>
    <div class="cv-title"><?= nl2br(Html::encode($displaySubject !== '' ? $displaySubject : 'Quotation')) ?></div>
    <?php if ($tagline !== ''): ?>
        <div class="cv-tagline"><?= Html::encode($tagline) ?></div>
    <?php endif; ?>
</div>
<div class="cv-edge"></div>

<div class="cv-body">
    <!-- Key facts -->
    <table width="100%" style="border-collapse:collapse;">
        <tr>
            <td style="width:25%; vertical-align:top;">
                <div class="cv-label">QUOTATION NO</div>
                <div class="cv-value"><?= Html::encode($displayQuoteNo) ?></div>
            </td>
            <td style="width:25%; vertical-align:top;">
                <div class="cv-label">DATE</div>
                <div class="cv-value"><?= Html::encode($displayDate) ?></div>
            </td>
            <td style="width:25%; vertical-align:top;">
                <div class="cv-label">VALID UNTIL</div>
                <div class="cv-value"><?= Html::encode($displayValidUntil !== '' ? $displayValidUntil : '—') ?></div>
            </td>
            <td style="width:25%; vertical-align:top;">
                <?php if ($hasCost): ?>
                    <div class="cv-label">ESTIMATED VALUE</div>
                    <div class="cv-value-big">₹<?= Html::encode($displayCost) ?></div>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <div class="cv-rule"></div>

    <!-- Parties -->
    <table width="100%" style="border-collapse:collapse;">
        <tr>
            <td style="width:50%; vertical-align:top; padding-right:8mm;">
                <div class="cv-label">PREPARED FOR</div>
                <div class="cv-party-name"><?= Html::encode($displayCompany) ?></div>
                <?php if ($displayAddress !== ''): ?>
                    <div class="cv-text"><?= nl2br(Html::encode($displayAddress)) ?></div>
                <?php endif; ?>
                <?php if ($displayContact !== '' || $displayPhone !== '' || $displayEmail !== ''): ?>
                    <div class="cv-text" style="margin-top:3mm;">
                        <?php if ($displayContact !== '' && $displayContact !== $displayCompany): ?>
                            <span class="cv-strong"><?= Html::encode($displayContact) ?></span><br>
                        <?php endif; ?>
                        <?php if ($displayPhone !== ''): ?><?= Html::encode($displayPhone) ?><br><?php endif; ?>
                        <?php if ($displayEmail !== ''): ?><?= Html::encode($displayEmail) ?><?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($shipAddress !== ''): ?>
                    <div class="cv-label" style="margin-top:4mm;">SHIP TO</div>
                    <div class="cv-text"><?= nl2br(Html::encode($shipAddress)) ?></div>
                <?php endif; ?>
            </td>
            <td style="width:50%; vertical-align:top;">
                <div class="cv-label">PREPARED BY</div>
                <div class="cv-party-name"><?= Html::encode($companyName) ?></div>
                <?php if ($people): ?>
                    <?php foreach ($people as $p): ?>
                        <div class="cv-text" style="margin-top:3mm;">
                            <?php if ($p['name'] !== ''): ?><span class="cv-strong"><?= Html::encode($p['name']) ?></span><br><?php endif; ?>
                            <?php if ($p['mobile'] !== ''): ?><?= Html::encode($p['mobile']) ?><br><?php endif; ?>
                            <?php if ($p['email'] !== ''): ?><?= Html::encode($p['email']) ?><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="cv-text"><?= Html::encode($companyLine) ?></div>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <div class="cv-note">
        <?php $greet = $displayContact !== '' ? $displayContact : $displayCompany; ?>
        <?php if ($greet !== '' && $greet !== '-'): ?>Dear <?= Html::encode($greet) ?>,<br><?php endif; ?>
        Thank you for the opportunity to work with you. The detailed scope, pricing and terms
        for this proposal follow on the next pages. We would be glad to walk you through any part of it.
    </div>
</div>

<!-- Company strip -->
<div class="cv-foot">
    <table width="100%" style="border-collapse:collapse;">
        <tr>
            <td class="cv-foot-cell" style="width:62%; padding:6mm 4mm 6mm 18mm;">
                <div class="cv-foot-name"><?= Html::encode($companyName) ?></div>
                <?= Html::encode($companyAddr) ?>
            </td>
            <td class="cv-foot-cell" style="width:38%; padding:6mm 18mm 6mm 4mm; text-align:right;">
                <?= Html::encode($companyLine) ?>
                <?php if ($companyGst !== ''): ?><br>GSTIN: <?= Html::encode($companyGst) ?><?php endif; ?>
            </td>
        </tr>
    </table>
</div>
