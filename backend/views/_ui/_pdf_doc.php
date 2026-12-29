<?php
/**
 * Quotation / tax invoice / proforma (mPDF). Data from backend\components\DocPdf.
 *
 * Reference design: the three sample PDFs kept (git-ignored) in the project root —
 * *_Invoice_*_ORIGINAL_FOR_RECIPIENT.pdf, *_Quotation_*.pdf and *_Proforma_*.pdf. The sizes
 * below are measured from them (A4, 30pt side margins — see DocPdf::PAGE): Roboto, 21pt company
 * name, 9.8pt body at 1.15 line height, 6pt black rule + 36pt grey number band, BILL TO / SHIP TO
 * in halves, ITEMS table between black rules, terms left and totals right, the stamp above
 * "AUTHORISED SIGNATORY FOR".
 *
 * mPDF applies flat class selectors (td.x) reliably but not nested ones, and does
 * not pass fonts from a <div> into tables — hence one class per cell type. Rules are
 * full-width colspan rows: cell borders leave notches where cells meet.
 *
 * In the browser (DocPdf::web(), $web = true) the same markup is shown on the invoice view
 * and preview pages: images load by URL, Roboto comes from backend/web/fonts and every
 * rule is scoped to .docweb so the page's own styles are not touched.
 *
 * @var array $d    DocPdf::fromQuotation() / fromInvoice()
 * @var bool  $web  render for a web page instead of mPDF
 */

use backend\components\Company;
use backend\components\DocPdf;
use backend\components\LineItems;
use yii\helpers\Html;

$web   = $web ?? false;
$e     = fn($v) => Html::encode((string)$v);
$num   = fn($v) => DocPdf::num($v);
$taxed = $d['mode'] !== LineItems::TAX_NONE;
$lines = $d['lines'];
$disc  = (bool)array_filter($lines, fn($l) => $l['disc'] > 0);

// Company block
$company = Company::get('legalName') ?: Company::get('name');
$address = trim((string)Company::get('address'));
foreach (['city', 'state'] as $k) {
    $v = trim(Company::get($k));
    if ($v !== '' && stripos($address, $v) === false) {
        $address .= ($address !== '' ? ', ' : '') . $v;
    }
}
$logo    = Company::logoPath();
$useLogo = is_file($logo) && (extension_loaded('gd') || !preg_match('/\.png$/i', $logo));
$sign    = Company::get('signature') !== '' ? Yii::getAlias('@webroot/' . ltrim(Company::get('signature'), '/')) : '';
$useSign = $sign !== '' && is_file($sign) && (extension_loaded('gd') || !preg_match('/\.png$/i', $sign));
if ($web) {
    // A browser loads the images by URL, not by file path.
    [$logo, $sign] = [Company::logoUrl(), Yii::getAlias('@web/' . ltrim(Company::get('signature'), '/'))];
}
$idLine  = array_filter([
    'Mobile'     => Company::get('phone'),
    'GSTIN'      => Company::get('gstin'),
    'PAN Number' => Company::get('pan'),
]);

// Subtotal quantity: only meaningful when every line uses the same unit.
$units  = array_unique(array_map(fn($l) => strtolower($l['unit']), array_filter($lines, fn($l) => $l['qty'] !== null)));
$sumQty = count($units) === 1 ? DocPdf::qty(array_sum(array_map(fn($l) => (float)$l['qty'], $lines))) : '';
$amountTotal = array_sum(array_column($lines, 'amount'));
// Short documents keep the items area open down to the subtotal, as the reference does.
$spacer = [1 => 17, 2 => 6][count($lines)] ?? 0;

// Notes / terms: terms of up to about a page sit beside the totals; longer ones flow below them.
$notes = trim($d['notes']);
$terms = trim($d['terms']);
$termsBeside = $notes === '' && $terms !== '' && mb_strlen($terms) <= 1800;
$leftHtml = '';
if ($notes !== '') {
    $leftHtml .= '<div class="lh">NOTES</div><div class="lt">' . DocPdf::text($notes) . '</div>';
} elseif ($termsBeside) {
    $leftHtml .= '<div class="lh">TERMS AND CONDITIONS</div><div class="lt">' . DocPdf::text($terms) . '</div>';
}
$bank = $d['bank'];
if ($bank) {
    $leftHtml .= '<div class="lh" style="margin-top:4mm;">BANK DETAILS</div><div class="lt">'
        . 'Name: ' . $e($bank->acc_name) . '<br>A/c No.: ' . $e($bank->acc_no) . '<br>IFSC: ' . $e($bank->ifsc)
        . '<br>Bank: ' . $e(trim($bank->bank_name . ', ' . $bank->branch, ', ')) . '</div>';
}
$signInner = ($useSign ? '<img src="' . $e($sign) . '" style="height:23mm;"><br>' : '<br><br><br><br>')
    . '<span style="font-size:5pt;">&nbsp;</span><br><b>AUTHORISED SIGNATORY FOR</b><br>' . $e($company);
// Beside long terms (floated right, as in the reference layout) so it never lands alone on a page.
$signHtml  = '<div class="sigf">' . $signInner . '</div>';

$cols = 6 + ($disc ? 1 : 0);
$hr   = fn(string $h, string $class = 'hr') => '<tr><td class="' . $class . '" colspan="' . $cols . '" style="height:' . $h . ';"></td></tr>';
?>
<?php ob_start(); ?>
    body, td, th, div, span, p { font-family: roboto; color: #000000; }
    span.m   { font-family: robotomedium; }
    td.doct  { font-family: robotomedium; font-size: 9.9pt; padding: 0 0 4.8mm 0; }
    span.dbadge { font-family: roboto; border: 0.26mm solid #868597; color: #868597; font-size: 9.9pt; padding: 0.5mm 1.2mm; }
    td.logo  { vertical-align: top; padding: 0 0 0 2.1mm; }
    td.coname { font-size: 21pt; font-weight: bold; line-height: 1.1; padding: 1.4mm 0 2.4mm 0; }
    td.coa   { font-size: 9.8pt; line-height: 1.15; padding: 0; }
    td.idc   { font-size: 9.8pt; line-height: 1.15; padding: 1.1mm 4.5mm 0 0; white-space: nowrap; }
    td.bar   { background: #000000; height: 2.1mm; font-size: 1pt; line-height: 1pt; padding: 0; }
    td.bandl { background: #e5e5e5; padding: 4.1mm 4.2mm; font-size: 10.5pt; }
    td.bandr { background: #e5e5e5; padding: 4.1mm 4.2mm; font-size: 10.5pt; text-align: right; }
    td.ph    { font-family: robotomedium; font-size: 10.5pt; vertical-align: top; padding: 2.4mm 0 0 0; }
    td.pn    { font-size: 10.5pt; font-weight: bold; vertical-align: top; padding: 1.5mm 0 0 0; }
    td.party { font-size: 9.8pt; line-height: 1.22; vertical-align: top; padding: 2mm 0 0 0; }
    td.pid   { font-size: 9.8pt; line-height: 1.38; vertical-align: top; padding: 0.4mm 0 0 0; }
    th.ih    { font-family: robotomedium; font-size: 10.5pt; font-weight: normal; text-align: left;  padding: 3.1mm 2.25mm; }
    th.ihr   { font-family: robotomedium; font-size: 10.5pt; font-weight: normal; text-align: right; padding: 3.1mm 2.25mm; }
    td.it    { font-size: 9.8pt; vertical-align: top; padding: 2.4mm 2.25mm 2.2mm 2.25mm; }
    td.itr   { font-size: 9.8pt; vertical-align: top; padding: 2.4mm 2.25mm 2.2mm 2.25mm; text-align: right; }
    div.ititle { font-size: 9.8pt; }
    div.isub { font-size: 8.2pt; color: #2e2e2e; line-height: 1.2; margin-top: 0.9mm; }
    span.pct { font-size: 7.5pt; color: #000000; }
    td.st    { font-size: 9.8pt; font-weight: bold; padding: 2.3mm 2.25mm; }
    td.str   { font-size: 9.8pt; font-weight: bold; padding: 2.3mm 2.25mm; text-align: right; }
    td.left  { vertical-align: top; padding: 3.6mm 4mm 0 2.0mm; font-size: 9.8pt; line-height: 1.15; }
    td.right { vertical-align: top; padding: 2.9mm 0 0 0; }
    div.lh   { font-size: 9.8pt; font-weight: bold; margin-bottom: 1.6mm; }
    div.lt   { font-size: 9.8pt; line-height: 1.15; }
    td.tl    { font-size: 9.8pt; text-align: right; padding: 0.25mm 0; }
    td.tv    { font-size: 9.8pt; text-align: right; padding: 0.25mm 0; }
    td.ttl   { font-size: 9.8pt; font-weight: bold; text-align: right; padding: 1.8mm 0; border-top: 0.25mm solid #7a7a7a; border-bottom: 0.25mm solid #7a7a7a; }
    td.ttv   { font-size: 9.8pt; font-weight: bold; text-align: right; padding: 1.8mm 0; border-top: 0.25mm solid #7a7a7a; border-bottom: 0.25mm solid #7a7a7a; }
    td.pl    { font-size: 9.8pt; text-align: right; padding: 0.25mm 0; }
    td.pv    { font-size: 9.8pt; text-align: right; padding: 0.25mm 0; }
    td.wh    { font-size: 9.8pt; font-weight: bold; text-align: right; padding: 4.6mm 1.9mm 0.5mm 0; }
    td.wt    { font-size: 9.8pt; text-align: right; line-height: 1.15; padding: 0 1.9mm 0 0; }
    td.sigc  { font-size: 9.8pt; text-align: right; line-height: 1.15; padding: 9.5mm 0 0 0; }
    div.terms { width: 48%; font-size: 9.8pt; line-height: 1.15; padding-left: 2mm; }
    td.hr    { background: #000000; padding: 0; font-size: 1pt; line-height: 1pt; }
    td.hrl   { background: #dfdfdf; padding: 0; font-size: 1pt; line-height: 1pt; }
    td.gap   { padding: 0; font-size: 1pt; line-height: 1pt; }
    div.sigf  { float: right; width: 42%; font-size: 9.8pt; text-align: right; line-height: 1.15; margin-top: 9.5mm; }
<?php
$css = ob_get_clean();
if ($web) {
    // Scope every rule to the document box ("body" becomes the box itself).
    $css = preg_replace_callback('/([^{}]+)\{/', fn($m) => implode(', ', array_map(
        fn($sel) => trim($sel) === 'body' ? '.docweb' : '.docweb ' . trim($sel), explode(',', $m[1]))) . ' {', $css);
    $fonts = Yii::getAlias('@web/fonts/roboto/');
    $css = "@font-face { font-family: roboto; src: url('{$fonts}Roboto-Regular.ttf'); font-weight: 400; font-style: normal; }\n"
        . "@font-face { font-family: roboto; src: url('{$fonts}Roboto-Bold.ttf'); font-weight: 700; font-style: normal; }\n"
        . "@font-face { font-family: roboto; src: url('{$fonts}Roboto-Italic.ttf'); font-weight: 400; font-style: italic; }\n"
        . "@font-face { font-family: robotomedium; src: url('{$fonts}Roboto-Medium.ttf'); font-weight: 400; }\n"
        . ".docweb { box-sizing: border-box; width: 210mm; max-width: 100%; min-height: 297mm; margin: 0 auto 24px; padding: 5.5mm 10.6mm 10mm;\n"
        . "  background: #fff; box-shadow: 0 1px 4px rgba(15, 23, 42, .14); font-size: 9.8pt; line-height: 1.15; text-align: left; }\n"
        . ".docweb table { border-collapse: collapse; } .docweb td, .docweb th { box-sizing: content-box; }\n"
        . ".docweb img { vertical-align: top; } .docweb b { font-weight: 700; }\n"
        . "@media print { .docweb { width: auto; min-height: 0; margin: 0; box-shadow: none; } }\n"
        . $css;
}
?>
<style>
<?= $css ?>
</style>
<?php if ($web): ?><div class="docweb"><?php endif; ?>
<?php
// One row per header line (mPDF ignores block spacing inside cells); the logo spans them all.
$coRows = ['<td class="coname" colspan="3">' . $e($company) . '</td>'];
if ($address !== '') {
    $coRows[] = '<td class="coa" colspan="3">' . $e($address) . '</td>';
}
if ($idLine) {
    $cells = '';
    $i = 0;
    foreach ($idLine as $label => $value) {
        $last  = ++$i === count($idLine);
        $span  = $last ? 4 - $i : 1;
        $cells .= '<td class="idc"' . ($last ? ($span > 1 ? ' colspan="' . $span . '"' : '') : ' width="' . [1 => '38.8mm', 2 => '50mm'][$i] . '"') . '><span class="m">' . $label . ':</span> ' . $e($value) . '</td>';
    }
    $coRows[] = $cells;
}
if (($em = Company::get('email')) !== '') {
    $coRows[] = '<td class="coa" colspan="3"><span class="m">Email:</span> ' . $e($em) . '</td>';
}
if (($web = Company::get('website')) !== '') {
    $coRows[] = '<td class="coa" colspan="3"><span class="m">Website:</span> ' . $e($web) . '</td>';
}
?>
<table width="100%" cellspacing="0" style="border-collapse:collapse;">
    <tr><td class="doct" colspan="4"><?= $e($d['title']) ?><?php if ($d['badge'] !== ''): ?>&nbsp;&nbsp;&nbsp;<span class="dbadge"><?= $e($d['badge']) ?></span><?php endif; ?></td></tr>
    <?php foreach ($coRows as $i => $row): ?>
    <tr>
        <?php if ($i === 0): ?><td class="logo" rowspan="<?= count($coRows) ?>"><?php if ($useLogo): ?><img src="<?= $e($logo) ?>" style="width:31.75mm;"><?php endif; ?></td><?php endif; ?>
        <?= $row ?>
    </tr>
    <?php endforeach; ?>
    <tr><td style="width:<?= $useLogo ? '39mm' : '0.1mm' ?>; padding:0;"></td><td style="width:38.8mm; padding:0;"></td><td style="width:50mm; padding:0;"></td><td style="padding:0;"></td></tr>
</table>

<table width="100%" cellspacing="0" style="border-collapse:collapse; margin-top:2.5mm;">
    <tr><td class="bar" colspan="2">&nbsp;</td></tr>
    <tr>
        <td class="bandl"><b><?= $e($d['noLabel']) ?>:</b> <?= $e($d['no']) ?>
            <?php foreach ($d['extra'] as $label => $value): ?><br><span style="font-size:8.5pt;"><b><?= $e($label) ?>:</b> <?= $e($value) ?></span><?php endforeach; ?>
        </td>
        <td class="bandr"><b><?= $e($d['dateLabel']) ?>:</b> <?= $e($d['date']) ?></td>
    </tr>
</table>

<?php $b = $d['billTo']; $s = $d['shipTo']; ?>
<?php
$bIds = array_filter([
    $b['mobile'] !== '' ? 'Mobile: ' . $e($b['mobile']) : '',
    $b['gstin'] !== '' ? 'GSTIN: ' . $e($b['gstin']) : '',
    $b['pan'] !== '' ? 'PAN Number: ' . $e($b['pan']) : '',
    $b['place'] !== '' ? 'Place of Supply: ' . $e($b['place']) : '',
]);
$w = $s ? ' width="50%"' : '';
?>
<table width="100%" cellspacing="0" style="border-collapse:collapse;">
    <tr><td class="ph"<?= $w ?>>BILL TO</td><?php if ($s): ?><td class="ph"<?= $w ?>>SHIP TO</td><?php endif; ?></tr>
    <tr><td class="pn"<?= $s ? ' style="padding-right:5mm;"' : '' ?>><?= $e($b['name'] ?: '-') ?></td><?php if ($s): ?><td class="pn"><?= $e($s['name']) ?></td><?php endif; ?></tr>
    <tr>
        <td class="party"<?= $s ? ' style="padding-right:5mm;"' : '' ?>><?= nl2br($e($b['address'])) ?></td>
        <?php if ($s): ?><td class="party" rowspan="2"><?= nl2br($e($s['address'])) ?></td><?php endif; ?>
    </tr>
    <tr><td class="pid"><?= implode('<br>', $bIds) ?></td></tr>
</table>

<table width="100%" cellspacing="0" style="border-collapse:collapse; margin-top:3.4mm;">
    <thead>
    <?= $hr('0.56mm') ?>
    <tr>
        <th class="ih">ITEMS</th>
        <th class="ihr" width="11%">HSN</th>
        <th class="ihr" width="13%">QTY.</th>
        <th class="ihr" width="9%">RATE</th>
        <?php if ($disc): ?><th class="ihr" width="7%">DISC</th><?php endif; ?>
        <th class="ihr" width="10.5%">TAX</th>
        <th class="ihr" width="13.5%">AMOUNT</th>
    </tr>
    <?= $hr('0.5mm') ?>
    </thead>
    <tbody>
    <?php foreach ($lines as $i => $l): ?>
    <tr>
        <td class="it">
            <div class="ititle"><?= $e(mb_strtoupper($l['title'])) ?></div>
            <?php if ($l['sub']): ?><div class="isub"><?= implode('<br>', array_map($e, $l['sub'])) ?></div><?php endif; ?>
        </td>
        <td class="itr"><?= $e($l['hsn']) ?></td>
        <td class="itr"><?= $l['qty'] !== null ? DocPdf::qty($l['qty']) . ($l['unit'] !== '' ? ' ' . $e(mb_strtoupper($l['unit'])) : '') : '' ?></td>
        <td class="itr"><?= $l['rate'] !== null ? $num($l['rate']) : '' ?></td>
        <?php if ($disc): ?><td class="itr"><?= $l['disc'] > 0 ? $num($l['disc']) . '%' : '' ?></td><?php endif; ?>
        <td class="itr"><?php if ($taxed): ?><?= $num($l['gst']) ?><br><span class="pct">(<?= $num($l['gstPct']) ?>%)</span><?php else: ?>-<?php endif; ?></td>
        <td class="itr"><?= $num($l['amount']) ?></td>
    </tr>
    <?php if ($spacer || $i < count($lines) - 1): ?><?= $hr('0.25mm', 'hrl') ?><?php endif; ?>
    <?php endforeach; ?>
    <?php if ($spacer): ?><?= $hr($spacer . 'mm', 'gap') ?><?php endif; ?>
    <?= $hr('0.56mm') ?>
    <tr>
        <td class="st">SUBTOTAL</td>
        <td class="str"></td>
        <td class="str"><?= $e($sumQty) ?></td>
        <td class="str"></td>
        <?php if ($disc): ?><td class="str"></td><?php endif; ?>
        <td class="str"><?= $taxed ? '₹ ' . $num($d['totals']['gst']) : '' ?></td>
        <td class="str">₹ <?= $num($amountTotal) ?></td>
    </tr>
    <?= $hr('0.53mm') ?>
    </tbody>
</table>

<table width="100%" cellspacing="0" style="border-collapse:collapse;">
    <tr>
        <td class="left" width="50%"><?= $leftHtml ?></td>
        <td class="right" width="50%">
            <table width="100%" cellspacing="0" style="border-collapse:collapse;">
                <?php foreach ($d['totals']['rows'] as [$label, $value]): ?>
                <tr><td class="tl"><?= $e($label) ?></td><td class="tv" width="38%"><?= $value < 0 ? '- ₹ ' . $num(-$value) : '₹ ' . $num($value) ?></td></tr>
                <?php endforeach; ?>
                <tr><td class="gap" colspan="2" style="height:1mm;"></td></tr>
                <tr><td class="ttl">Total Amount</td><td class="ttv" width="38%">₹ <?= $num($d['totals']['total']) ?></td></tr>
                <?php if ($d['paid']): $p = $d['paid']; ?>
                <tr><td class="pl" style="padding-top:2mm;">Received Amount</td><td class="pv" style="padding-top:2mm;">₹ <?= $num($p['received']) ?></td></tr>
                <?php if ($p['tds'] > 0): ?><tr><td class="pl">TDS</td><td class="pv">₹ <?= $num($p['tds']) ?></td></tr><?php endif; ?>
                <tr><td class="pl"><b>Balance</b></td><td class="pv"><b>₹ <?= $num($p['balance']) ?></b></td></tr>
                <?php endif; ?>
            </table>
            <table width="100%" cellspacing="0" style="border-collapse:collapse;">
                <tr><td class="wh">Total Amount (in words)</td></tr>
                <tr><td class="wt"><?= $e(DocPdf::words((float)$d['totals']['total'])) ?></td></tr>
                <?php if ($d['exempt'] !== ''): ?><tr><td class="wt" style="padding-top:2mm;">(<?= $e($d['exempt']) ?>)</td></tr><?php endif; ?>
                <?php if ($termsBeside || $terms === ''): ?><tr><td class="sigc"><?= $signInner ?></td></tr><?php endif; ?>
            </table>
        </td>
    </tr>
</table>

<?php if (!$termsBeside && $terms !== ''): ?>
<?= $signHtml ?>
<div class="terms" style="margin-top:7mm;"><div class="lh">TERMS AND CONDITIONS</div><?= DocPdf::text($terms) ?></div>
<div style="clear:both;"></div>
<?php endif; ?>
<?php if ($web): ?></div><?php endif; ?>
