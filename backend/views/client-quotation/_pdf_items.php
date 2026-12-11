<?php
/**
 * Quotation sheet (mPDF) — page 1 of an item-based quotation. One bordered box:
 * title, "To" + quote details, the line items (columns run down to the totals),
 * GST summary, total in words, then terms / bank details beside the signatory.
 * The running header and footer come from _pdf_estimate_frame.
 *
 * mPDF applies flat class selectors (td.c) reliably but not nested ones, and does
 * not pass fonts from a <div> into tables — hence one class per cell type.
 *
 * @var backend\models\ClientQuotation $model
 * @var backend\models\BankDetail|null $bank
 * @var backend\models\Developer|null  $developer  person who prepared the quote
 */

use backend\components\Company;
use backend\components\LineItems;
use backend\components\Money;
use backend\models\ClientQuotationItem;
use yii\helpers\Html;

$items  = $model->items;
$mode   = (int)($model->tax_mode ?: LineItems::TAX_INTRA);
$t      = LineItems::totals(array_map(fn(ClientQuotationItem $i) => $i->toLine(), $items), $mode);
$money  = fn($v, int $dp = 2) => Money::inr($v, $dp, false);
$qty    = fn($v) => rtrim(rtrim(number_format((float)$v, 3, '.', ''), '0'), '.');
$lines  = fn(?string $text) => array_values(array_filter(array_map('trim', explode("\n", (string)$text)), 'strlen'));
$client = $model->client;
$hasDisc = $t['discount_total'] > 0;
$taxed   = $mode !== LineItems::TAX_NONE;

$quoteDate = $model->quote_date ? strtotime($model->quote_date) : time();
$cols      = 7 + ($hasDisc ? 1 : 0);          // NO, Particulars, HSN, Qty, Rate, [Disc], GST, Amount

$toName     = trim((string)($client->company_name ?? '')) ?: trim((string)($client->client_name ?? ''));
$toContact  = trim((string)($client->contact_person ?? ''));
$toAddress  = trim((string)($model->address ?: ($client->address ?? '')));
$preparedBy = trim((string)($developer->developer_name ?? ''));
$preparedPh = trim((string)($developer->official_mobile_no ?? $developer->mobile ?? ''));

// Keep the item area a decent height on short quotes, like a printed estimate sheet.
$fillerMm = max(0, 9 - count($items)) * 9;

// Totals block rows: [label, value].
$sumRows = [['Sub Total', $money($t['sub_total'])]];
if ($hasDisc) {
    $sumRows[] = ['Discount', '-' . $money($t['discount_total'])];
    $sumRows[] = ['Taxable amount', $money($t['taxable_total'])];
}
foreach ($t['by_rate'] as $rate => $r) {
    if ($mode === LineItems::TAX_INTRA) {
        $half = round($r['gst'] / 2, 2);
        $sumRows[] = ['CGST @ ' . ((float)$rate / 2) . '%', $money($half)];
        $sumRows[] = ['SGST @ ' . ((float)$rate / 2) . '%', $money($r['gst'] - $half)];
    } elseif ($mode === LineItems::TAX_INTER) {
        $sumRows[] = ['IGST @ ' . (float)$rate . '%', $money($r['gst'])];
    }
}
if ((float)$t['round_off'] != 0) {
    $sumRows[] = ['Round off', $money($t['round_off'])];
}

$border = '#cdd8cf';
$line   = '0.3mm solid ' . $border;
?>
<style>
    td, th, div, span { font-family: dejavusans; color: #1f2a37; }
    table.box { width: 100%; border: <?= $line ?>; border-collapse: collapse; }
    table.inner { width: 100%; border-collapse: collapse; }
    td.title { background: #eef4ef; text-align: center; padding: 4mm 3mm 3.5mm; border-bottom: <?= $line ?>; }
    td.party { vertical-align: top; padding: 3mm; font-size: 9pt; line-height: 1.5; }
    th.h  { background: #eef4ef; font-weight: normal; font-size: 8.5pt; padding: 2.4mm 2mm; text-align: left;  border-top: <?= $line ?>; border-bottom: <?= $line ?>; }
    th.hr { background: #eef4ef; font-weight: normal; font-size: 8.5pt; padding: 2.4mm 2mm; text-align: right; border-top: <?= $line ?>; border-bottom: <?= $line ?>; }
    td.c0 { font-size: 9pt; padding: 2.4mm 2mm; vertical-align: top; }
    td.c  { font-size: 9pt; padding: 2.4mm 2mm; vertical-align: top; border-left: <?= $line ?>; }
    td.cr { font-size: 9pt; padding: 2.4mm 2mm; vertical-align: top; border-left: <?= $line ?>; text-align: right; }
    td.lbl { font-size: 9pt; padding: 1.6mm 2mm; text-align: right; }
    td.val { font-size: 9pt; padding: 1.6mm 2mm; text-align: right; }
    td.glbl { background: #eef4ef; font-weight: bold; font-size: 10.5pt; padding: 2.6mm 2mm; text-align: right; border-top: <?= $line ?>; border-bottom: <?= $line ?>; }
    td.words { font-size: 9pt; text-align: right; padding: 2.6mm 2mm; border-bottom: <?= $line ?>; }
    td.foot { vertical-align: top; padding: 3mm; font-size: 8.5pt; line-height: 1.55; }
    span.muted { color: #6b7280; }
    div.item { font-weight: bold; font-size: 9.5pt; }
    div.sub  { color: #6b7280; font-size: 8.2pt; margin-top: 0.8mm; }
    div.fh   { font-weight: bold; font-size: 9pt; margin-bottom: 1mm; }
</style>
<table class="box">
    <tr><td colspan="<?= $cols ?>" class="title">
        <span style="font-size:16pt;">Quotation</span><br>
        <span style="font-size:9.5pt; line-height:2;">Quotation Date : <?= date('d F Y', $quoteDate) ?></span>
    </td></tr>

    <tr><td colspan="<?= $cols ?>" style="padding:0;">
        <table class="inner">
            <tr>
                <td width="56%" class="party" style="border-right: <?= $line ?>;">
                    <b>TO :</b><br>
                    <b><?= Html::encode($toName ?: '-') ?></b><br>
                    <?php if ($toContact !== '' && $toContact !== $toName): ?><?= Html::encode($toContact) ?><br><?php endif; ?>
                    <?php if ($toAddress !== ''): ?><?= nl2br(Html::encode($toAddress)) ?><br><?php endif; ?>
                    <?php if (!empty($client->phone)): ?>Phone : <?= Html::encode($client->phone) ?><br><?php endif; ?>
                    <?php if (!empty($client->gst_no)): ?>GSTIN : <?= Html::encode($client->gst_no) ?><?php endif; ?>
                </td>
                <td width="44%" class="party">
                    <b>Quotation No</b> : <?= Html::encode($model->quote_no ?: '-') ?><br>
                    <b>Date</b> : <?= date('d/ M /Y', $quoteDate) ?><br>
                    <?php if ($model->valid_until): ?><b>Valid until</b> : <?= date('d-M-Y', strtotime($model->valid_until)) ?><br><?php endif; ?>
                    <?php if ($model->project_name): ?><b>Project</b> : <?= Html::encode($model->project_name) ?><br><?php endif; ?>
                    <?php if ($preparedBy !== ''): ?><b>Contact</b> : <?= Html::encode($preparedBy . ($preparedPh !== '' ? ' · ' . $preparedPh : '')) ?><br><?php endif; ?>
                    <?php if ($taxed): ?><span class="muted"><?= Html::encode(LineItems::taxModeOptions()[$mode] ?? '') ?></span><?php endif; ?>
                </td>
            </tr>
        </table>
    </td></tr>

    <tr>
        <th class="h" width="6%">NO</th>
        <th class="h">Particulars</th>
        <th class="h" width="12%">HSN / SAC</th>
        <th class="hr" width="12%">Qty</th>
        <th class="hr" width="11%">Rate (₹)</th>
        <?php if ($hasDisc): ?><th class="hr" width="7%">Disc</th><?php endif; ?>
        <th class="hr" width="7%">GST</th>
        <th class="hr" width="14%">Amount (₹)</th>
    </tr>

    <?php foreach ($items as $i => $it):
        $desc  = $lines($it->description);
        $head  = $desc[0] ?? '-';
        $rest  = array_slice($desc, 1);
        $short = trim((string)($it->product->short_description ?? ''));
        if ($short !== '' && stripos((string)$it->description, $short) === false) {
            $rest[] = $short;
        }
        ?>
        <tr>
            <td class="c0"><?= sprintf('%02d', $i + 1) ?></td>
            <td class="c">
                <div class="item"><?= Html::encode($head) ?></div>
                <?php foreach ($rest as $sub): ?><div class="sub">• <?= Html::encode($sub) ?></div><?php endforeach; ?>
            </td>
            <td class="c"><?= Html::encode($it->hsn_sac ?: '-') ?></td>
            <td class="cr"><?= $qty($it->quantity) ?>&nbsp;<?= Html::encode($it->unit) ?></td>
            <td class="cr"><?= $money($it->unit_price) ?></td>
            <?php if ($hasDisc): ?><td class="cr"><?= (float)$it->discount_percent ? (float)$it->discount_percent . '%' : '-' ?></td><?php endif; ?>
            <td class="cr"><?= $taxed ? (float)$it->gst_rate . '%' : '-' ?></td>
            <td class="cr"><?= $money($it->line_total) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if ($fillerMm > 0): ?>
        <tr>
            <?php for ($c = 0; $c < $cols; $c++): ?><td class="<?= $c === 0 ? 'c0' : 'c' ?>" style="height:<?= $fillerMm ?>mm;"></td><?php endfor; ?>
        </tr>
    <?php endif; ?>

    <?php foreach ($sumRows as $n => [$label, $value]):
        $top = $n === 0 ? 'border-top: ' . $line . '; padding-top: 3mm;' : ''; ?>
        <tr>
            <td colspan="<?= $cols - 1 ?>" class="lbl" style="<?= $top ?>"><?= Html::encode($label) ?></td>
            <td class="val" style="<?= $top ?>"><?= $value ?></td>
        </tr>
    <?php endforeach; ?>
    <tr>
        <td colspan="<?= $cols - 1 ?>" class="glbl">Total :</td>
        <td class="glbl">₹<?= $money($t['rounded_total'], 0) ?></td>
    </tr>
    <tr><td colspan="<?= $cols ?>" class="words"><?= Html::encode(LineItems::amountInWords($t['rounded_total'])) ?></td></tr>

    <tr><td colspan="<?= $cols ?>" style="padding:0;">
        <table class="inner">
            <tr>
                <td width="56%" class="foot" style="border-right: <?= $line ?>;">
                    <?php if ($terms = $lines($model->terms)): ?>
                        <div class="fh">Terms &amp; Conditions</div>
                        <?php foreach ($terms as $l): ?>• <?= Html::encode($l) ?><br><?php endforeach; ?>
                    <?php endif; ?>
                    <?php if ($notes = $lines($model->notes)): ?>
                        <div class="fh" style="margin-top:2.5mm;">Notes</div>
                        <?php foreach ($notes as $l): ?>• <?= Html::encode($l) ?><br><?php endforeach; ?>
                    <?php endif; ?>
                    <?php if ($bank && !$bank->isPlaceholder()): ?>
                        <div class="fh" style="margin-top:2.5mm;">Bank details</div>
                        <?= Html::encode($bank->acc_name) ?> · A/c <?= Html::encode($bank->acc_no) ?><br>
                        IFSC <?= Html::encode($bank->ifsc) ?> · <?= Html::encode(trim($bank->bank_name . ', ' . $bank->branch, ', ')) ?>
                    <?php endif; ?>
                </td>
                <td width="44%" class="foot" style="text-align:center;">
                    <b style="font-size:9.5pt;"><?= Html::encode(mb_strtoupper(Company::get('legalName') ?: Company::get('name'))) ?></b>
                    <br><br><br><br><br>
                    Date : <?= date('d F Y', $quoteDate) ?><br>
                    <b>Authorised Signatory</b>
                </td>
            </tr>
        </table>
    </td></tr>
</table>
