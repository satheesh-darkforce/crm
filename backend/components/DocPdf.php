<?php

namespace backend\components;

use backend\models\ClientModel;
use backend\models\ClientQuotation;
use backend\models\ClientQuotationItem;
use backend\models\Invoice;
use Mpdf\Mpdf;
use Yii;

/**
 * Quotation / tax invoice / proforma PDF in one layout (views/_ui/_pdf_doc.php):
 * company block, number + date band, Bill To / Ship To, items with HSN, qty, rate,
 * tax and amount, subtotal, notes or terms beside the totals, amount in words and
 * the authorised signatory.
 *
 *   $d = DocPdf::fromQuotation($quote);   $d = DocPdf::fromInvoice($invoice);
 *   $mpdf = DocPdf::mpdf();  $mpdf->WriteHTML(DocPdf::html($d));
 */
class DocPdf
{
    /** GST state codes (first two digits of a GSTIN). */
    public const STATES = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand',
        '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya',
        '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
        '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh', '97' => 'Other Territory',
    ];

    public static function mpdf(): Mpdf
    {
        $tempDir = Yii::getAlias('@runtime/mpdf');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        return new Mpdf(self::fontConfig() + [
            'tempDir' => $tempDir, 'format' => 'A4',
            'margin_left' => self::PAGE['margin-left'], 'margin_right' => self::PAGE['margin-right'],
            'margin_top' => self::PAGE['margin-top'], 'margin_bottom' => self::PAGE['margin-bottom'],
            'margin_header' => 0, 'margin_footer' => 5,
        ]);
    }

    /** Page margins (mm) of the reference invoice: content 30pt from the left/right edges, title 15pt from the top. */
    public const PAGE = ['margin-left' => 10.6, 'margin-right' => 10.6, 'margin-top' => 5.5, 'margin-bottom' => 10];

    /**
     * mPDF font settings for quotations, invoices and proformas: Roboto (backend/web/fonts/roboto,
     * Apache 2.0) with DejaVu Sans standing in for any character Roboto lacks (☛ and the like).
     */
    public static function fontConfig(): array
    {
        $defaults = (new \Mpdf\Config\ConfigVariables())->getDefaults();
        $fonts    = (new \Mpdf\Config\FontVariables())->getDefaults();
        return [
            'fontDir'          => array_merge($defaults['fontDir'], [Yii::getAlias('@backend/web/fonts/roboto')]),
            'fontdata'         => $fonts['fontdata'] + [
                'roboto'       => ['R' => 'Roboto-Regular.ttf', 'B' => 'Roboto-Bold.ttf', 'I' => 'Roboto-Italic.ttf'],
                'robotomedium' => ['R' => 'Roboto-Medium.ttf'],
            ],
            'default_font'     => 'roboto',
            'useSubstitutions' => true,
            'backupSubsFont'   => ['dejavusans'],
        ];
    }

    public static function html(array $d): string
    {
        return Yii::$app->view->renderFile('@backend/views/_ui/_pdf_doc.php', ['d' => $d]);
    }

    /** The same document as HTML for a web page (invoice view / preview), A4 wide. */
    public static function web(array $d): string
    {
        return Yii::$app->view->renderFile('@backend/views/_ui/_pdf_doc.php', ['d' => $d, 'web' => true]);
    }

    /** Ready PDF bytes. */
    public static function output(array $d): string
    {
        $mpdf = self::mpdf();
        $mpdf->SetTitle($d['title'] . ' ' . $d['no']);
        $mpdf->WriteHTML(self::html($d));
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    // ─── Builders ───────────────────────────────────────────────────────────

    public static function fromQuotation(ClientQuotation $q): array
    {
        $mode   = (int)($q->tax_mode ?: LineItems::TAX_INTRA);
        $items  = $q->items;
        $t      = LineItems::totals(array_map(fn(ClientQuotationItem $i) => $i->toLine(), $items), $mode);
        $client = $q->client;

        $lines = [];
        foreach ($items as $it) {
            $text  = (string)$it->description;
            $short = trim((string)($it->product->short_description ?? ''));
            if ($short !== '' && stripos($text, $short) === false) {
                $text .= "\n" . $short;
            }
            $lines[] = self::line($text, $it->hsn_sac, $it->quantity, $it->unit, $it->unit_price, $it->discount_percent,
                $mode === LineItems::TAX_NONE ? 0 : $it->gst_rate, $mode === LineItems::TAX_NONE ? 0 : $it->gst_amount, $it->line_total);
        }

        // Billing address is the one on the quote (filled from the client); the client record is the fallback.
        $billAddress = trim((string)$q->address) ?: trim((string)($client->address ?? ''));
        $billName    = $client ? (trim((string)$client->company_name) ?: (string)$client->client_name) : '';
        // Ship To follows the "same as billing" tick: the billing name and address, or the shipping address.
        $shipTo      = $q->shipsElsewhere()
            ? ['name' => $billName, 'address' => trim((string)$q->shipping_address)]
            : ($billAddress !== '' ? ['name' => $billName, 'address' => $billAddress] : null);
        $byRate = [];
        foreach ($t['by_rate'] as $rate => $r) {
            $byRate[(string)$rate] = (float)$r['gst'];
        }

        return [
            'kind'      => 'quotation',
            'title'     => 'QUOTATION',
            'badge'     => '',
            'noLabel'   => 'Quotation No.',
            'dateLabel' => 'Quotation Date',
            'no'        => (string)$q->quote_no,
            'date'      => self::date($q->quote_date),
            'extra'     => array_filter([
                'Valid Until' => $q->valid_until ? self::date($q->valid_until) : '',
                'Project'     => trim((string)$q->project_name),
            ]),
            'billTo'    => self::party($client, $billName, $billAddress, $mode),
            'shipTo'    => $shipTo,
            'lines'     => $lines,
            'mode'      => $mode,
            'totals'    => self::totals($t['sub_total'], $t['discount_total'], $t['taxable_total'], $byRate, $mode, $t['round_off'], $t['rounded_total']),
            'paid'      => null,
            'notes'     => (string)$q->notes,
            'terms'     => (string)$q->terms,
            'bank'      => null,
            'exempt'    => '',
        ];
    }

    public static function fromInvoice(Invoice $inv): array
    {
        $proforma = (int)$inv->invoice_role === 2;
        $type     = (int)$inv->invoice_type;            // 1 IGST · 2 CGST+SGST · 3 none
        $mode     = $type === 1 ? LineItems::TAX_INTER : ($type === 2 ? LineItems::TAX_INTRA : LineItems::TAX_NONE);
        $details  = $inv->details ?? [];
        $perLine  = false;
        foreach ($details as $d) {
            if ($d->gst_rate !== null) { $perLine = true; break; }
        }
        // Classic invoices carry one GST rate for the whole bill.
        $flatRate = $type === 1 ? (float)$inv->igst_percent : ($type === 2 ? (float)$inv->cgst_percent + (float)$inv->sgst_percent : 0.0);

        $lines = $byRate = [];
        $gross = $discount = 0.0;
        foreach ($details as $d) {
            $taxable = (float)$d->amount;
            $rate    = $mode === LineItems::TAX_NONE ? 0.0 : ($perLine ? (float)$d->gst_rate : $flatRate);
            $gst     = $mode === LineItems::TAX_NONE ? 0.0 : ($perLine ? (float)$d->gst_amount : round($taxable * $flatRate / 100, 2));
            if ($gst > 0) {
                $byRate[(string)(float)$rate] = round(($byRate[(string)(float)$rate] ?? 0) + $gst, 2);
            }
            $qty  = $d->quantity !== null && (float)$d->quantity > 0 ? $d->quantity : null;
            $unitRate = $d->unit_rate !== null && (float)$d->unit_rate > 0 ? $d->unit_rate : null;
            // Discount only on line-item invoices that record one (classic qty / rate are informational).
            $lineGross = $perLine && (float)$d->discount_percent > 0 && $qty !== null && $unitRate !== null ? round((float)$qty * (float)$unitRate, 2) : $taxable;
            $gross    += $lineGross;
            $discount += max(0, $lineGross - $taxable);
            $lines[] = self::line((string)$d->particulars, $d->sac, $qty, $d->unit ?: '', $unitRate, $d->discount_percent, $rate, $gst, $taxable + $gst);
        }
        if (!$perLine) {
            // Use the bill's own tax split so the rows add up to its totals.
            $byRate = $mode === LineItems::TAX_NONE || $flatRate <= 0 ? [] : [(string)$flatRate => round((float)$inv->igst_amount + (float)$inv->cgst_amount + (float)$inv->sgst_amount, 2)];
        }
        ksort($byRate, SORT_NUMERIC);

        // Bill To: the address snapshot (first line = name), else the client record.
        $client  = $inv->client;
        $snap    = array_values(array_filter(array_map('trim', preg_split('/\R|<br\s*\/?>/i', (string)$inv->to_address)), 'strlen'));
        $name    = $snap[0] ?? ($client ? (trim((string)$client->company_name) ?: (string)$client->client_name) : '');
        // The snapshot may end in a "GST: …" line; the GSTIN is printed on its own line already.
        $address = $snap ? implode("\n", array_filter(array_slice($snap, 1), fn($l) => !preg_match('/^GST(IN)?\s*(No\.?)?\s*[:\-]/i', $l))) : trim((string)($client->address ?? ''));
        $gstin   = trim((string)($inv->client_gst_no ?: ($client->gst_no ?? '')));
        $bill    = self::party($client, $name, $address, $mode, $gstin);

        // Ship To follows the invoice's "same as billing" tick, as on quotations.
        $ship = $inv->shipsElsewhere()
            ? ['name' => trim((string)$inv->shipping_name) ?: $name, 'address' => trim((string)$inv->shipping_address)]
            : ($address !== '' ? ['name' => $name, 'address' => $address] : null);

        $taxable = (float)$inv->grand_total;
        $paid    = null;
        if (!$proforma) {
            $tds  = (float)$inv->tds_amount;
            $paid = ['received' => (float)$inv->paid_amount, 'tds' => $tds,
                     'balance' => max(0, round((float)$inv->net_total - (float)$inv->paid_amount - $tds, 2))];
        }

        return [
            'kind'      => $proforma ? 'proforma' : 'invoice',
            'title'     => $proforma ? 'PROFORMA INVOICE' : 'TAX INVOICE',
            'badge'     => $proforma ? '' : 'ORIGINAL FOR RECIPIENT',
            'noLabel'   => $proforma ? 'Proforma Invoice No.' : 'Invoice No.',
            'dateLabel' => $proforma ? 'Proforma Date' : 'Invoice Date',
            'no'        => (string)($inv->invoice_no ?: ($proforma ? 'PI-' . $inv->id : 'Draft')),
            'date'      => self::date($inv->invoice_date),
            'extra'     => array_filter(['LUT ARN' => trim((string)$inv->lut_arn)]),
            'billTo'    => $bill,
            'shipTo'    => $ship,
            'lines'     => $lines,
            'mode'      => $mode,
            'totals'    => self::totals($gross > $taxable ? $gross : $taxable, $gross > $taxable ? $discount : 0, $taxable, $byRate, $mode,
                (float)$inv->round_off, (float)$inv->net_total),
            'paid'      => $paid,
            'notes'     => '',
            'terms'     => (string)$inv->terms_and_conditions,
            'bank'      => $inv->bank && !$inv->bank->isPlaceholder() ? $inv->bank : null,
            'exempt'    => (int)$inv->tax_exempted === 1 && trim((string)$inv->tax_exempt_reason) !== '' ? trim((string)$inv->tax_exempt_reason) : '',
        ];
    }

    // ─── Helpers ────────────────────────────────────────────────────────────

    private static function line(string $text, $hsn, $qty, $unit, $rate, $disc, $gstRate, $gst, $amount): array
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/\R/', $text)), 'strlen'));
        return [
            'title'  => $parts[0] ?? '-',
            'sub'    => array_slice($parts, 1),
            'hsn'    => trim((string)$hsn),
            'qty'    => $qty,
            'unit'   => trim((string)$unit),
            'rate'   => $rate,
            'disc'   => (float)$disc,
            'gstPct' => (float)$gstRate,
            'gst'    => (float)$gst,
            'amount' => (float)$amount,
        ];
    }

    /** Totals block rows: [label, value, style]. */
    private static function totals(float $gross, float $discount, float $taxable, array $byRate, int $mode, float $roundOff, float $total): array
    {
        $rows = [];
        if ($discount > 0) {
            $rows[] = ['Gross Amount', $gross];
            $rows[] = ['Discount', -$discount];
        }
        $rows[] = ['Taxable Amount', $taxable];
        $gstTotal = 0.0;
        foreach ($byRate as $rate => $gst) {
            $gstTotal += $gst;
            if ($mode === LineItems::TAX_INTRA) {
                $half = round($gst / 2, 2);
                $rows[] = ['CGST @' . self::num((float)$rate / 2) . '%', $half];
                $rows[] = ['SGST @' . self::num((float)$rate / 2) . '%', round($gst - $half, 2)];
            } elseif ($mode === LineItems::TAX_INTER) {
                $rows[] = ['IGST @' . self::num((float)$rate) . '%', $gst];
            }
        }
        if (round($roundOff, 2) != 0) {
            $rows[] = ['Round Off', $roundOff];
        }
        return ['rows' => $rows, 'total' => $total, 'gst' => round($gstTotal, 2)];
    }

    private static function party(?ClientModel $client, string $name, string $address, int $mode, ?string $gstin = null): array
    {
        $gstin = strtoupper(trim((string)($gstin ?? ($client->gst_no ?? ''))));
        $valid = (bool)preg_match('/^\d{2}[A-Z0-9]{13}$/', $gstin);
        return [
            'name'    => trim($name),
            'address' => trim($address),
            'mobile'  => trim((string)($client->phone ?? '')),
            'gstin'   => $gstin,
            'pan'     => $valid ? substr($gstin, 2, 10) : '',
            'place'   => self::placeOfSupply($client, $gstin, $address, $mode),
        ];
    }

    public static function placeOfSupply(?ClientModel $client, string $gstin, string $address, int $mode): string
    {
        if (preg_match('/^(\d{2})/', $gstin, $m) && isset(self::STATES[$m[1]])) {
            return self::STATES[$m[1]];
        }
        if ($client && (int)$client->client_type === ClientModel::TYPE_INTERNATIONAL) {
            return 'Outside India';
        }
        if ($mode === LineItems::TAX_INTRA || ($client && (int)$client->client_type === ClientModel::TYPE_INTRASTATE)) {
            return Company::get('state');
        }
        foreach (self::STATES as $state) {
            if ($state !== 'Other Territory' && stripos($address, $state) !== false) {
                return $state;
            }
        }
        return '';
    }

    /** Indian grouping, up to 2 decimals without trailing zeros: 3,06,828.9 · 1,350. */
    public static function num($v): string
    {
        $s = Money::inr(round((float)$v, 2), 2, false);
        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    public static function qty($v): string
    {
        return rtrim(rtrim(number_format((float)$v, 3, '.', ''), '0'), '.');
    }

    /** "Five Lakh Thirty Three Thousand … Rupees and Eighty Five Paise". */
    public static function words(float $amount): string
    {
        $w = LineItems::amountInWords($amount);                       // "Rupees X[ and Y Paise] Only"
        $w = preg_replace('/^Rupees\s+/', '', preg_replace('/\s+Only$/', '', $w));
        return preg_match('/^(.*?) and (.* Paise)$/', $w, $m) ? $m[1] . ' Rupees and ' . $m[2] : $w . ' Rupees';
    }

    private static function date($v): string
    {
        return $v && strtotime((string)$v) ? date('d/m/Y', strtotime((string)$v)) : '';
    }

    /**
     * Notes / terms text for mPDF: line breaks kept, the pointing-hand emoji shown
     * as ☛ (the PDF font has no colour emoji), other emoji dropped.
     */
    public static function text(string $s): string
    {
        $s = str_replace(['👉', '👉🏻', '👉🏼', '👉🏽', '👉🏾', '👉🏿'], '☛ ', $s);
        $s = preg_replace('/[\x{1F000}-\x{1FAFF}\x{FE0F}\x{200D}]/u', '', $s);
        return nl2br(htmlspecialchars(trim($s), ENT_QUOTES, 'UTF-8'));
    }
}
