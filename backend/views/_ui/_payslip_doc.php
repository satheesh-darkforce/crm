<?php
/**
 * Payslip — one layout for the PDF (mPDF) and the browser print view.
 * Data from backend\components\PayslipDoc::fromPayslip() / fromCsv().
 *
 * mPDF only applies flat class selectors (td.x) reliably and does not pass fonts from a
 * <div> into tables, so every cell type has its own class and widths are set on cells.
 *
 * @var array $d
 * @var bool  $forPdf   true: mPDF (logo by file path, no screen chrome)
 * @var bool  $toolbar  true: browser view with Print / Close buttons
 */

use backend\components\Company;
use backend\components\PayslipDoc;
use yii\helpers\Html;

$e   = fn($v) => Html::encode((string)$v);
$rs  = fn($v) => PayslipDoc::money((float)$v);
$dash = fn($v) => trim((string)$v) !== '' ? Html::encode((string)$v) : '<span class="muted">—</span>';

$company = Company::get('legalName') ?: Company::get('name');
$address = trim((string)Company::get('address'));
foreach (['city', 'state'] as $k) {
    $v = trim(Company::get($k));
    if ($v !== '' && stripos($address, $v) === false) {
        $address .= ($address !== '' ? ', ' : '') . $v;
    }
}
$contact = Company::contactLine('  ·  ');
$logoFile = Company::logoPath();
$hasLogo  = Company::get('logo') !== '' && is_file($logoFile) && (!$forPdf || extension_loaded('gd') || !preg_match('/\.png$/i', $logoFile));
$logoSrc  = $forPdf ? $logoFile : Company::logoUrl();

$emp   = $d['employee'];
$sub   = implode('  ·  ', array_filter([$emp['designation'], $emp['code']]));
$rows  = max(count($d['earnings']), count($d['deductions']), 1);
$strip = ['Monthly CTC' => '₹' . $rs($d['ctc'])] + $d['attendance'];
$cellW = round(100 / count($strip), 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Payslip — <?= $e($d['monthLabel']) ?> — <?= $e($d['name']) ?></title>
<style>
    body, td, th, div, span, p { font-family: dejavusans, "DejaVu Sans", "Segoe UI", Arial, sans-serif; color: #1f2937; }
    body { margin: 0; font-size: 9pt; }
    table { border-collapse: collapse; }
    .muted { color: #9ca3af; }

    td.logo   { width: 26mm; vertical-align: middle; padding: 0 4mm 0 0; }
    td.co     { vertical-align: middle; font-size: 8pt; line-height: 1.5; color: #4b5563; }
    div.coname { font-size: 14pt; font-weight: bold; color: #111827; margin-bottom: 0.8mm; }
    td.doc    { vertical-align: middle; text-align: right; width: 52mm; }
    div.doct  { font-size: 15pt; font-weight: bold; letter-spacing: 1.5pt; color: #166534; }
    div.docm  { font-size: 9.5pt; color: #4b5563; margin-top: 0.8mm; }
    td.rule   { background: #166534; height: 1mm; font-size: 1pt; padding: 0; }

    td.who    { vertical-align: middle; padding: 5mm 0 4mm 0; }
    div.lbl   { font-size: 7pt; font-weight: bold; letter-spacing: 0.8pt; color: #6b7280; }
    div.ename { font-size: 13pt; font-weight: bold; color: #111827; margin-top: 0.8mm; }
    div.esub  { font-size: 8.5pt; color: #4b5563; margin-top: 0.6mm; }
    td.netbox { vertical-align: middle; text-align: right; width: 62mm; background: #f0fdf4; border: 0.3mm solid #bbf7d0; padding: 3.2mm 4.5mm; }
    div.netlbl { font-size: 7pt; font-weight: bold; letter-spacing: 0.8pt; color: #166534; }
    div.netamt { font-size: 18pt; font-weight: bold; color: #14532d; margin-top: 0.6mm; }

    td.kl     { font-size: 8pt; color: #6b7280; padding: 1.6mm 2mm 1.6mm 0; width: 26mm; border-bottom: 0.2mm solid #eef0f3; }
    td.kv     { font-size: 8.6pt; color: #111827; padding: 1.6mm 4mm 1.6mm 0; border-bottom: 0.2mm solid #eef0f3; }
    td.gap    { width: 8mm; }

    td.kpi    { background: #f8fafc; border: 0.25mm solid #e5e7eb; padding: 2.2mm 3mm; vertical-align: top; }
    div.kpil  { font-size: 6.8pt; font-weight: bold; letter-spacing: 0.5pt; color: #6b7280; }
    div.kpiv  { font-size: 10.5pt; font-weight: bold; color: #111827; margin-top: 0.6mm; }

    td.sec    { font-size: 7.5pt; font-weight: bold; letter-spacing: 0.8pt; color: #6b7280; padding: 0 0 1.6mm 0; }
    th.h      { font-size: 7.5pt; font-weight: bold; letter-spacing: 0.6pt; color: #374151; background: #f3f4f6; text-align: left; padding: 2.2mm 3mm; border-bottom: 0.3mm solid #d1d5db; }
    th.hr     { font-size: 7.5pt; font-weight: bold; letter-spacing: 0.6pt; color: #374151; background: #f3f4f6; text-align: right; padding: 2.2mm 3mm; border-bottom: 0.3mm solid #d1d5db; }
    td.c      { font-size: 8.8pt; padding: 2.1mm 3mm; border-bottom: 0.2mm solid #eef0f3; }
    td.cr     { font-size: 8.8pt; padding: 2.1mm 3mm; border-bottom: 0.2mm solid #eef0f3; text-align: right; }
    span.note { font-size: 7pt; color: #9ca3af; }
    td.t      { font-size: 9pt; font-weight: bold; padding: 2.4mm 3mm; border-top: 0.4mm solid #9ca3af; background: #fafafa; }
    td.tr     { font-size: 9pt; font-weight: bold; padding: 2.4mm 3mm; border-top: 0.4mm solid #9ca3af; background: #fafafa; text-align: right; }

    td.sl     { font-size: 8.6pt; padding: 1.4mm 3mm; color: #374151; }
    td.sr     { font-size: 8.6pt; padding: 1.4mm 3mm; text-align: right; color: #374151; }
    td.sl2    { font-size: 9pt; font-weight: bold; padding: 2mm 3mm; border-top: 0.3mm solid #d1d5db; }
    td.sr2    { font-size: 9pt; font-weight: bold; padding: 2mm 3mm; border-top: 0.3mm solid #d1d5db; text-align: right; }

    td.netbar { background: #14532d; padding: 0; }
    td.netl   { color: #ffffff; font-size: 10pt; font-weight: bold; padding: 3.2mm 4mm; }
    td.netr   { color: #ffffff; font-size: 13pt; font-weight: bold; padding: 3.2mm 4mm; text-align: right; }
    span.netf { font-size: 7.5pt; font-weight: normal; color: #bbf7d0; }
    td.words  { font-size: 8.6pt; color: #374151; padding: 2.4mm 4mm; background: #f0fdf4; border-bottom: 0.3mm solid #bbf7d0; }

    td.rem    { font-size: 8.4pt; color: #374151; padding: 3mm 0 0 0; line-height: 1.5; }
    td.foot   { font-size: 7.5pt; color: #6b7280; text-align: center; padding: 6mm 0 0 0; line-height: 1.6; border-top: 0.2mm solid #e5e7eb; }

<?php if (!$forPdf): ?>
    html { background: #eef0f3; }
    body { padding: 14px 0 40px; }
    .sheet { width: 182mm; margin: 0 auto; background: #fff; padding: 12mm 14mm 10mm; box-shadow: 0 2px 14px rgba(15,23,42,.12); border-radius: 4px; }
    .bar { width: 210mm; margin: 0 auto 12px; text-align: right; }
    .bar button { font: 600 13px "Segoe UI", Arial, sans-serif; padding: 8px 18px; margin-left: 8px; border: 0; border-radius: 6px; cursor: pointer; }
    .bar .p { background: #166534; color: #fff; } .bar .c { background: #fff; color: #374151; border: 1px solid #d1d5db; }
    td.netbar, td.rule, td.netbox, td.words, td.kpi, th.h, th.hr, td.t, td.tr { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    @page { size: A4; margin: 12mm; }
    @media print {
        html, body { background: #fff; padding: 0; }
        .bar { display: none !important; }
        .sheet { box-shadow: none; padding: 0; width: auto; border-radius: 0; }
    }
<?php endif; ?>
</style>
</head>
<body>
<?php if ($toolbar): ?>
<div class="bar">
    <button type="button" class="p" onclick="window.print()">Print / Save as PDF</button>
    <button type="button" class="c" onclick="window.close()">Close</button>
</div>
<?php endif; ?>
<div class="sheet">

<!-- Company and title -->
<table width="100%">
    <tr>
        <?php if ($hasLogo): ?><td class="logo"><img src="<?= $e($logoSrc) ?>" style="height:15mm;" alt=""></td><?php endif; ?>
        <td class="co">
            <div class="coname"><?= $e($company) ?></div>
            <?php if ($address !== ''): ?><?= $e($address) ?><br><?php endif; ?>
            <?php if ($contact !== ''): ?><?= $e($contact) ?><?php endif; ?>
        </td>
        <td class="doc">
            <div class="doct">PAYSLIP</div>
            <div class="docm"><?= $e($d['monthLabel']) ?></div>
        </td>
    </tr>
</table>
<table width="100%" style="margin-top:4mm;"><tr><td class="rule">&nbsp;</td></tr></table>

<!-- Employee and net pay -->
<table width="100%">
    <tr>
        <td class="who">
            <div class="lbl">EMPLOYEE</div>
            <div class="ename"><?= $e($d['name']) ?></div>
            <?php if ($sub !== ''): ?><div class="esub"><?= $e($sub) ?></div><?php endif; ?>
        </td>
        <td class="netbox">
            <div class="netlbl">NET PAY</div>
            <div class="netamt">₹<?= $rs($d['net']) ?></div>
        </td>
    </tr>
</table>

<!-- Employee details -->
<table width="100%" style="margin-top:1mm;">
    <?php $L = $emp['left']; $R = $emp['right']; $lk = array_keys($L); $rk = array_keys($R); ?>
    <?php for ($i = 0, $n = max(count($L), count($R)); $i < $n; $i++): ?>
    <tr>
        <td class="kl"><?= isset($lk[$i]) ? $e($lk[$i]) : '' ?></td>
        <td class="kv"><?= isset($lk[$i]) ? $dash($L[$lk[$i]]) : '' ?></td>
        <td class="gap"></td>
        <td class="kl"><?= isset($rk[$i]) ? $e($rk[$i]) : '' ?></td>
        <td class="kv"><?= isset($rk[$i]) ? $dash($R[$rk[$i]]) : '' ?></td>
    </tr>
    <?php endfor; ?>
</table>

<!-- CTC and attendance -->
<table width="100%" style="margin-top:5mm;">
    <tr>
        <?php $first = true; foreach ($strip as $label => $value): ?>
        <td class="kpi" width="<?= $cellW ?>%"<?= $first ? '' : ' style="border-left:0;"' ?>>
            <div class="kpil"><?= $e(strtoupper($label)) ?></div>
            <div class="kpiv"><?= $e($value) ?></div>
        </td>
        <?php $first = false; endforeach; ?>
    </tr>
</table>

<?php if ($d['adjust']): ?>
<!-- From CTC to earned gross -->
<table width="100%" style="margin-top:5mm;">
    <tr><td class="sec" colspan="2">SALARY SUMMARY</td></tr>
    <tr><td class="sl">Monthly CTC</td><td class="sr">₹<?= $rs($d['ctc']) ?></td></tr>
    <?php foreach ($d['adjust'] as [$label, $amount]): ?>
    <tr><td class="sl">Less: <?= $e($label) ?><?= $label === 'Loss of pay' && (float)($d['attendance']['LOP days'] ?? 0) > 0 ? ' (' . $e($d['attendance']['LOP days']) . ' days)' : '' ?></td><td class="sr">− ₹<?= $rs($amount) ?></td></tr>
    <?php endforeach; ?>
    <tr><td class="sl2">Pay after loss of pay</td><td class="sr2">₹<?= $rs($d['afterLop']) ?></td></tr>
</table>
<?php endif; ?>

<!-- Earnings and deductions -->
<table width="100%" style="margin-top:5mm;">
    <tr>
        <td width="49%" style="vertical-align:top; padding:0;">
            <table width="100%">
                <tr><th class="h">EARNINGS</th><th class="hr">AMOUNT (₹)</th></tr>
                <?php for ($i = 0; $i < $rows; $i++): $r = $d['earnings'][$i] ?? null; ?>
                <tr><td class="c"><?= $r ? $e($r[0]) : '&nbsp;' ?></td><td class="cr"><?= $r ? $rs($r[1]) : '' ?></td></tr>
                <?php endfor; ?>
                <tr><td class="t">Gross earnings</td><td class="tr"><?= $rs($d['totalEarnings']) ?></td></tr>
            </table>
        </td>
        <td width="2%"></td>
        <td width="49%" style="vertical-align:top; padding:0;">
            <table width="100%">
                <tr><th class="h">DEDUCTIONS</th><th class="hr">AMOUNT (₹)</th></tr>
                <?php for ($i = 0; $i < $rows; $i++): $r = $d['deductions'][$i] ?? null; ?>
                <tr>
                    <td class="c"><?= $r ? $e($r[0]) . ($r[2] !== '' ? ' <span class="note">' . $e($r[2]) . '</span>' : '') : ($i === 0 ? '<span class="muted">No deductions</span>' : '&nbsp;') ?></td>
                    <td class="cr"><?= $r ? $rs($r[1]) : '' ?></td>
                </tr>
                <?php endfor; ?>
                <tr><td class="t">Total deductions</td><td class="tr"><?= $rs($d['totalDeductions']) ?></td></tr>
            </table>
        </td>
    </tr>
</table>

<!-- Net pay -->
<table width="100%" style="margin-top:5mm;">
    <tr><td class="netbar">
        <table width="100%"><tr>
            <td class="netl">Net pay <span class="netf">&nbsp;(Gross earnings − Total deductions)</span></td>
            <td class="netr">₹<?= $rs($d['net']) ?></td>
        </tr></table>
    </td></tr>
    <tr><td class="words"><b>In words:</b> <?= $e($d['words']) ?></td></tr>
</table>

<?php if ($d['remarks'] !== ''): ?>
<table width="100%"><tr><td class="rem"><b>Remarks:</b> <?= nl2br($e($d['remarks'])) ?></td></tr></table>
<?php endif; ?>

<table width="100%" style="margin-top:9mm;">
    <tr><td class="foot">
        This is a system-generated payslip and does not need a signature.<br>
        <?= $e($company) ?><?= $contact !== '' ? '  ·  ' . $e($contact) : '' ?>  ·  Generated on <?= date('d M Y') ?>
    </td></tr>
</table>

</div>
</body>
</html>
