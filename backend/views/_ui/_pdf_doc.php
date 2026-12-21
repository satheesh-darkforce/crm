<?php
/**
 * Quotation / tax invoice / proforma (mPDF). Data from backend\components\DocPdf.
 *
 * mPDF applies flat class selectors (td.x) reliably but not nested ones, and does
 * not pass fonts from a <div> into tables — hence one class per cell type.
 *
 * @var array $d  DocPdf::fromQuotation() / fromInvoice()
 */

use backend\components\Company;
use backend\components\DocPdf;
use backend\components\LineItems;
use yii\helpers\Html;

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
$idLine  = array_filter([
    'Mobile'     => Company::get('phone'),
    'GSTIN'      => Company::get('gstin'),
    'PAN Number' => Company::get('pan'),
]);

// Subtotal quantity: only meaningful when every line uses the same unit.
$units  = array_unique(array_map(fn($l) => strtolower($l['unit']), array_filter($lines, fn($l) => $l['qty'] !== null)));
$sumQty = count($units) === 1 ? DocPdf::qty(array_sum(array_map(fn($l) => (float)$l['qty'], $lines))) . ' ' . strtoupper(reset($units)) : '';
$amountTotal = array_sum(array_column($lines, 'amount'));

// Notes / terms: short text sits beside the totals; long terms flow below them.
$notes = trim($d['notes']);
$terms = trim($d['terms']);
$termsBeside = $notes === '' && $terms !== '' && mb_strlen($terms) <= 1400;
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
$signInner = ($useSign ? '<img src="' . $e($sign) . '" style="height:20mm;"><br>' : '<br><br><br><br>')
    . '<b>AUTHORISED SIGNATORY FOR</b><br>' . $e($company);
$signHtml  = '<div class="sig">' . $signInner . '</div>';

$cols = 6 + ($disc ? 1 : 0);
?>
<style>
    body, td, th, div, span, p { font-family: dejavusans; color: #111827; }
    td.doct  { font-size: 9.5pt; padding: 0 0 3mm 0; }
    span.badge { border: 0.25mm solid #9ca3af; color: #6b7280; font-size: 8pt; padding: 0.6mm 1.6mm; }
    td.logo  { width: 38mm; vertical-align: middle; padding: 0 5mm 0 0; }
    td.co    { vertical-align: middle; font-size: 8.6pt; line-height: 1.45; }
    div.coname { font-size: 21pt; font-weight: bold; margin-bottom: 1.5mm; }
    td.bar   { background: #000000; height: 2.2mm; font-size: 1pt; padding: 0; }
    td.bandl { background: #e5e5e5; padding: 4mm 5mm; font-size: 10pt; }
    td.bandr { background: #e5e5e5; padding: 4mm 5mm; font-size: 10pt; text-align: right; }
    td.party { vertical-align: top; padding: 4mm 0 2mm 0; font-size: 9pt; line-height: 1.5; }
    div.ph   { font-size: 9.5pt; margin-bottom: 1.6mm; }
    div.pn   { font-size: 10.5pt; font-weight: bold; margin-bottom: 1mm; }
    th.ih    { font-size: 9.5pt; font-weight: normal; text-align: left;  padding: 3.2mm 2mm; border-top: 0.5mm solid #000; border-bottom: 0.7mm solid #000; }
    th.ihr   { font-size: 9.5pt; font-weight: normal; text-align: right; padding: 3.2mm 2mm; border-top: 0.5mm solid #000; border-bottom: 0.7mm solid #000; }
    td.it    { font-size: 9pt; vertical-align: top; padding: 3.2mm 2mm; border-bottom: 0.2mm solid #d1d5db; }
    td.itr   { font-size: 9pt; vertical-align: top; padding: 3.2mm 2mm; border-bottom: 0.2mm solid #d1d5db; text-align: right; }
    div.ititle { font-size: 9pt; }
    div.isub { font-size: 7.6pt; color: #374151; line-height: 1.35; }
    span.pct { font-size: 7pt; color: #6b7280; }
    td.st    { font-size: 9.5pt; font-weight: bold; padding: 3mm 2mm; border-top: 0.7mm solid #000; border-bottom: 0.7mm solid #000; }
    td.str   { font-size: 9.5pt; font-weight: bold; padding: 3mm 2mm; border-top: 0.7mm solid #000; border-bottom: 0.7mm solid #000; text-align: right; }
    td.left  { vertical-align: top; padding: 4mm 6mm 0 0; font-size: 8.8pt; line-height: 1.45; }
    td.right { vertical-align: top; padding: 3mm 0 0 0; }
    div.lh   { font-size: 9pt; font-weight: bold; margin-bottom: 1mm; }
    div.lt   { font-size: 8.8pt; line-height: 1.45; }
    td.tl    { font-size: 9pt; text-align: right; padding: 0.8mm 3mm; }
    td.tv    { font-size: 9pt; text-align: right; padding: 0.8mm 0; }
    td.ttl   { font-size: 9.5pt; font-weight: bold; text-align: right; padding: 2mm 3mm; border-top: 0.25mm solid #111; border-bottom: 0.25mm solid #111; }
    td.ttv   { font-size: 9.5pt; font-weight: bold; text-align: right; padding: 2mm 0; border-top: 0.25mm solid #111; border-bottom: 0.25mm solid #111; }
    td.pl    { font-size: 9pt; text-align: right; padding: 0.8mm 3mm; }
    td.pv    { font-size: 9pt; text-align: right; padding: 0.8mm 0; }
    td.wh    { font-size: 9pt; font-weight: bold; text-align: right; padding: 5mm 0 0.6mm 0; }
    td.wt    { font-size: 9pt; text-align: right; line-height: 1.45; padding: 0; }
    td.sigc  { font-size: 9pt; text-align: right; line-height: 1.5; padding: 8mm 0 0 0; }
    div.sig  { font-size: 9pt; text-align: right; margin-top: 7mm; line-height: 1.5; }
    div.terms { width: 52%; font-size: 8.8pt; line-height: 1.45; }
</style>

<table width="100%" cellspacing="0" style="border-collapse:collapse;">
    <tr><td class="doct" colspan="2"><?= $e($d['title']) ?><?php if ($d['badge'] !== ''): ?>&nbsp;&nbsp;<span class="badge"><?= $e($d['badge']) ?></span><?php endif; ?></td></tr>
    <tr>
        <?php if ($useLogo): ?><td class="logo"><img src="<?= $e($logo) ?>" style="width:33mm;"></td><?php endif; ?>
        <td class="co" <?= $useLogo ? '' : 'colspan="2"' ?>>
            <div class="coname"><?= $e($company) ?></div>
            <?php if ($address !== ''): ?><?= $e($address) ?><br><?php endif; ?>
            <?php foreach ($idLine as $label => $value): ?><b><?= $label ?>:</b> <?= $e($value) ?>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<?php endforeach; ?>
            <?php if ($idLine): ?><br><?php endif; ?>
            <?php if (($em = Company::get('email')) !== ''): ?><b>Email:</b> <?= $e($em) ?><br><?php endif; ?>
            <?php if (($web = Company::get('website')) !== ''): ?><b>Website:</b> <?= $e($web) ?><?php endif; ?>
        </td>
    </tr>
</table>

<table width="100%" cellspacing="0" style="border-collapse:collapse; margin-top:4mm;">
    <tr><td class="bar" colspan="2">&nbsp;</td></tr>
    <tr>
        <td class="bandl"><b><?= $e($d['noLabel']) ?>:</b> <?= $e($d['no']) ?>
            <?php foreach ($d['extra'] as $label => $value): ?><br><span style="font-size:8.5pt;"><b><?= $e($label) ?>:</b> <?= $e($value) ?></span><?php endforeach; ?>
        </td>
        <td class="bandr"><b><?= $e($d['dateLabel']) ?>:</b> <?= $e($d['date']) ?></td>
    </tr>
</table>

<?php $b = $d['billTo']; $s = $d['shipTo']; ?>
<table width="100%" cellspacing="0" style="border-collapse:collapse;">
    <tr>
        <td class="party" width="<?= $s ? '50%' : '100%' ?>">
            <div class="ph">BILL TO</div>
            <div class="pn"><?= $e($b['name'] ?: '-') ?></div>
            <?php if ($b['address'] !== ''): ?><?= nl2br($e($b['address'])) ?><br><?php endif; ?>
            <?php if ($b['mobile'] !== ''): ?>Mobile: <?= $e($b['mobile']) ?><br><?php endif; ?>
            <?php if ($b['gstin'] !== ''): ?>GSTIN: <?= $e($b['gstin']) ?><br><?php endif; ?>
            <?php if ($b['pan'] !== ''): ?>PAN Number: <?= $e($b['pan']) ?><br><?php endif; ?>
            <?php if ($b['place'] !== ''): ?>Place of Supply: <?= $e($b['place']) ?><?php endif; ?>
        </td>
        <?php if ($s): ?>
        <td class="party" width="50%" style="padding-left:4mm;">
            <div class="ph">SHIP TO</div>
            <?php if ($s['name'] !== ''): ?><div class="pn"><?= $e($s['name']) ?></div><?php endif; ?>
            <?= nl2br($e($s['address'])) ?>
        </td>
        <?php endif; ?>
    </tr>
</table>

<table width="100%" cellspacing="0" style="border-collapse:collapse; margin-top:3mm;">
    <thead>
    <tr>
        <th class="ih">ITEMS</th>
        <th class="ihr" width="11%">HSN</th>
        <th class="ihr" width="15%">QTY.</th>
        <th class="ihr" width="10%">RATE</th>
        <?php if ($disc): ?><th class="ihr" width="8%">DISC</th><?php endif; ?>
        <th class="ihr" width="12%">TAX</th>
        <th class="ihr" width="14%">AMOUNT</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($lines as $l): ?>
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
    <?php endforeach; ?>
    <tr>
        <td class="st">SUBTOTAL</td>
        <td class="str"></td>
        <td class="str"><?= $e($sumQty) ?></td>
        <td class="str"></td>
        <?php if ($disc): ?><td class="str"></td><?php endif; ?>
        <td class="str"><?= $taxed ? '₹ ' . $num($d['totals']['gst']) : '' ?></td>
        <td class="str">₹ <?= $num($amountTotal) ?></td>
    </tr>
    </tbody>
</table>

<table width="100%" cellspacing="0" style="border-collapse:collapse;">
    <tr>
        <td class="left" width="52%"><?= $leftHtml ?></td>
        <td class="right" width="48%">
            <table width="100%" cellspacing="0" style="border-collapse:collapse;">
                <?php foreach ($d['totals']['rows'] as [$label, $value]): ?>
                <tr><td class="tl"><?= $e($label) ?></td><td class="tv" width="38%"><?= $value < 0 ? '- ₹ ' . $num(-$value) : '₹ ' . $num($value) ?></td></tr>
                <?php endforeach; ?>
                <tr><td class="ttl">Total Amount</td><td class="ttv">₹ <?= $num($d['totals']['total']) ?></td></tr>
                <?php if ($d['paid']): $p = $d['paid']; ?>
                <tr><td class="pl" style="padding-top:2.5mm;">Received Amount</td><td class="pv" style="padding-top:2.5mm;">₹ <?= $num($p['received']) ?></td></tr>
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
<div class="terms" style="margin-top:7mm;"><div class="lh">TERMS AND CONDITIONS</div><?= DocPdf::text($terms) ?></div>
<?= $signHtml ?>
<?php endif; ?>
