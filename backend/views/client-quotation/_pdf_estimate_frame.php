<?php
/**
 * Running header or footer of the quotation sheet pages (mPDF HTML header/footer).
 *
 * @var string                          $part  'header' | 'footer'
 * @var backend\models\ClientQuotation $model
 */

use backend\components\Company;
use yii\helpers\Html;

$company = Company::get('legalName') ?: Company::get('name');
?>
<?php if ($part === 'header'):
    $logo    = Company::logoPath();
    // mPDF needs GD for PNG transparency; fall back to the name without it.
    $useLogo = is_file($logo) && (extension_loaded('gd') || !preg_match('/\.png$/i', $logo));
    $client  = $model->client;
    $who     = trim((string)($client->company_name ?? '')) ?: trim((string)($client->client_name ?? ''));
    $topLine = implode('  |  ', array_filter([trim((string)$model->project_name), $who]));
    $date    = date('d M Y', $model->quote_date ? strtotime($model->quote_date) : time());
    ?>
    <table width="100%" style="border-collapse:collapse; font-family:dejavusans, sans-serif; border-bottom:0.3mm solid #dfe7e1;">
        <tr>
            <td width="45%" style="vertical-align:middle; padding-bottom:2.5mm;">
                <?php if ($useLogo): ?>
                    <img src="<?= Html::encode($logo) ?>" style="height:13mm;">
                <?php else: ?>
                    <span style="font-size:14pt; font-weight:bold; color:#2f7a4a;"><?= Html::encode($company) ?></span>
                <?php endif; ?>
            </td>
            <td width="55%" style="vertical-align:middle; text-align:right; padding-bottom:2.5mm;">
                <?php if ($topLine !== ''): ?><div style="font-size:9.5pt; color:#2f7a4a;"><?= Html::encode($topLine) ?></div><?php endif; ?>
                <div style="font-size:8pt; color:#6b7280; margin-top:1mm;">Ref: <?= Html::encode($model->quote_no ?: '-') ?> · <?= $date ?></div>
            </td>
        </tr>
    </table>
<?php else: ?>
    <table width="100%" style="border-collapse:collapse; font-family:dejavusans, sans-serif; font-size:7.8pt; color:#6b7280; border-top:0.3mm solid #dfe7e1;">
        <tr>
            <td style="padding-top:2mm;"><?= Html::encode(implode(' · ', array_filter([$company, Company::get('phone'), Company::get('email') ?: Company::get('website')]))) ?></td>
            <td style="padding-top:2mm; text-align:right;">Page {PAGENO} of {nbpg}</td>
        </tr>
    </table>
<?php endif; ?>
