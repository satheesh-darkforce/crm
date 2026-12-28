<?php

namespace backend\components;

use backend\models\Developer;
use backend\models\Payslip;
use Yii;

/**
 * One payslip layout for every route that shows or downloads a payslip:
 *  - payslip/print, payslip/download-pdf           → fromPayslip()  (saved payslip + its detail rows)
 *  - payslip-upload/view-payslip, /download-payslip → fromCsv()      (row of the monthly payslip CSV)
 *
 * Both builders return the same array; html() renders it with views/_ui/_payslip_doc.php
 * (mPDF-safe markup that also prints cleanly from a browser) and pdf() returns the bytes.
 */
class PayslipDoc
{
    /** From a saved payslip record (payslip + payslip_detail). */
    public static function fromPayslip(Payslip $m, ?Developer $dev = null): array
    {
        $dev   ??= $m->developer;
        $gross   = (float)$m->gross_salary;
        $lopDays = (float)$m->total_lop;
        $days    = $m->month_year ? ((int)date('t', strtotime($m->month_year)) ?: 30) : 30;
        $lopAmt  = ($gross > 0 && $lopDays > 0) ? round($gross / $days * $lopDays) : 0.0;

        $earnings = $deductions = [];
        foreach ($m->details as $d) {
            if ((int)$d->type === 1) {
                $earnings[] = [self::label($d->title), (float)$d->amount];
            } else {
                $note = ((int)$d->deduction_type === 1 && (float)$d->deduction_percentage > 0)
                    ? rtrim(rtrim(number_format((float)$d->deduction_percentage, 2), '0'), '.') . '%' : '';
                $deductions[] = [self::label($d->title), (float)$d->amount, $note];
            }
        }

        return self::finish([
            'month'      => $m->month_year,
            'employee'   => self::employee($dev, (string)$m->name, (string)$m->emp_id, (string)$m->designation),
            'attendance' => [
                'Month days'    => $days,
                'Paid days'     => max(0, $days - $lopDays),
                'LOP days'      => $lopDays,
                'Leave taken'   => (float)$m->leave_taken,
                'Late / perm.'  => (float)$m->late_permission,
            ],
            'ctc'        => $gross,
            'adjust'     => [['Loss of pay', $lopAmt]],
            'earnings'   => $earnings,
            'deductions' => $deductions,
            'net'        => (float)$m->actual_salary,
            'remarks'    => (string)$m->remarks,
        ]);
    }

    /**
     * From one row of the monthly payslip CSV (keys upper-cased, as PayslipUploadController reads them).
     * @param array $r  e.g. ['TOTAL PAY' => 21000, 'BASIC' => 10500, ...]
     */
    public static function fromCsv(array $r, ?Developer $dev, string $empCode, string $month): array
    {
        $n = fn(string $k) => (float)str_replace(',', '', trim((string)($r[$k] ?? '')));

        $totalPay = $n('TOTAL PAY');
        $lopAmt   = $n('LOP (RS)');
        if ($lopAmt < 1 && $totalPay > $n('PAY AFTER LOP') && $n('PAY AFTER LOP') > 0) {
            $lopAmt = $totalPay - $n('PAY AFTER LOP');
        }
        // Split PF / ESI into employer and employee shares when the CSV has no split columns.
        $pf  = $n('PF');
        $esi = $n('ESI');
        $erPf  = isset($r['EMPLOYER EPF CONTRIBUTION']) && $r['EMPLOYER EPF CONTRIBUTION'] !== '' ? $n('EMPLOYER EPF CONTRIBUTION') : round($pf / 2, 2);
        $eePf  = isset($r['EMPLOYEE EPF CONTRIBUTION']) && $r['EMPLOYEE EPF CONTRIBUTION'] !== '' ? $n('EMPLOYEE EPF CONTRIBUTION') : round($pf / 2, 2);
        $eeEsi = isset($r['EMPLOYEE ESI CONTRIBUTION']) && $r['EMPLOYEE ESI CONTRIBUTION'] !== '' ? $n('EMPLOYEE ESI CONTRIBUTION') : round($esi / 4 * 0.75, 2);
        $erEsi = isset($r['EMPLOYER ESI CONTRIBUTION']) && $r['EMPLOYER ESI CONTRIBUTION'] !== '' ? $n('EMPLOYER ESI CONTRIBUTION') : round($esi - $eeEsi, 2);

        $days    = (int)date('t', strtotime($month)) ?: 30;
        $lopDays = $n('LOP');

        return self::finish([
            'month'      => $month,
            'employee'   => self::employee($dev, (string)($dev->developer_name ?? ($r['EMP NAME'] ?? '')), $empCode, (string)($dev->designation ?? '')),
            'attendance' => [
                'Month days'    => $days,
                'Paid days'     => max(0, $days - $lopDays),
                'LOP days'      => $lopDays,
            ],
            'ctc'        => $totalPay,
            'adjust'     => [['Loss of pay', $lopAmt]],
            'earnings'   => [
                ['Basic', $n('BASIC')], ['Dearness allowance (DA)', $n('DA')], ['House rent allowance (HRA)', $n('HRA')],
                ['Other allowances', $n('OTHERS')], ['Allowance', $n('ALLOWANCE')], ['Incentive', $n('INCENTIVE')],
            ],
            'deductions' => [
                // The employer's PF / ESI share is taken out of this pay too, so it is listed
                // here; that keeps Gross earnings − Total deductions = Net pay.
                ['PF — employee share', $eePf, ''], ['PF — employer share', $erPf, ''],
                ['ESI — employee share', $eeEsi, ''], ['ESI — employer share', $erEsi, ''],
                ['Professional tax', $n('PT'), ''], ['TDS', $n('TDS'), ''],
                ['Other deduction', $n('OTHER DEDUCTION'), ''],
            ],
            'net'        => $n('NET PAY'),
            'remarks'    => '',
        ]);
    }

    public static function html(array $d, bool $forPdf = false, bool $toolbar = false): string
    {
        return Yii::$app->view->renderFile('@backend/views/_ui/_payslip_doc.php', ['d' => $d, 'forPdf' => $forPdf, 'toolbar' => $toolbar]);
    }

    public static function pdf(array $d): string
    {
        $tempDir = Yii::getAlias('@runtime/mpdf');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $mpdf = new \Mpdf\Mpdf([
            'tempDir' => $tempDir, 'format' => 'A4', 'default_font' => 'dejavusans',
            'margin_left' => 14, 'margin_right' => 14, 'margin_top' => 12, 'margin_bottom' => 14, 'margin_footer' => 6,
        ]);
        $mpdf->SetTitle('Payslip ' . $d['monthLabel'] . ' - ' . $d['name']);
        $mpdf->WriteHTML(self::html($d, true));
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    /** File name for downloads: Payslip_Nov_2026_GD001.pdf */
    public static function fileName(array $d): string
    {
        return 'Payslip_' . date('M_Y', strtotime($d['month'])) . ($d['code'] !== '' ? '_' . preg_replace('/[^A-Za-z0-9_-]/', '', $d['code']) : '') . '.pdf';
    }

    /** Indian grouping, no decimals unless there are paise: 1,25,000 / 682.50 */
    public static function money(float $v): string
    {
        $v = round($v, 2);
        $s = Money::inr($v, 2, false);
        return str_ends_with($s, '.00') ? substr($s, 0, -3) : $s;
    }

    // ── helpers ────────────────────────────────────────────────────────────

    private static function employee(?Developer $dev, string $name, string $code, string $designation): array
    {
        $doj = $dev && $dev->doj && strtotime($dev->doj) ? date('d M Y', strtotime($dev->doj)) : '';
        $acc = preg_replace('/\s+/', '', (string)($dev->account_number ?? ''));
        return [
            'name'        => trim($name) ?: '-',
            'code'        => trim($code),
            'designation' => trim($designation),
            // Two columns of label => value; empty values show as a dash.
            'left'  => [
                'Employee code' => trim($code),
                'Designation'   => trim($designation),
                'Date of joining' => $doj,
                'PAN'           => strtoupper(trim((string)($dev->pan ?? ''))),
            ],
            'right' => [
                'Bank'          => trim((string)($dev->bank ?? '')),
                'Account no.'   => strlen($acc) > 4 ? str_repeat('X', min(8, strlen($acc) - 4)) . substr($acc, -4) : $acc,
                'PF / UAN'      => trim(implode(' / ', array_filter([trim((string)($dev->pf_details ?? '')), trim((string)($dev->uan_details ?? ''))]))),
                'ESI no.'       => trim((string)($dev->esi_details ?? '')),
            ],
        ];
    }

    /** Fill in labels, drop zero rows, compute totals and words. */
    private static function finish(array $d): array
    {
        $d['earnings']   = array_values(array_filter($d['earnings'], fn($r) => abs($r[1]) >= 0.005));
        $d['deductions'] = array_values(array_filter($d['deductions'], fn($r) => abs($r[1]) >= 0.005));
        $d['adjust']     = array_values(array_filter($d['adjust'], fn($r) => abs($r[1]) >= 0.005));

        // If the saved figures do not add up (older payslips, hand-edited CSVs), show the
        // difference as its own line rather than printing totals that contradict each other.
        $diff = round(array_sum(array_column($d['earnings'], 1)) - array_sum(array_column($d['deductions'], 1)) - $d['net'], 2);
        if (abs($diff) >= 1) {
            if ($diff > 0) { $d['deductions'][] = ['Other adjustments', $diff, '']; }
            else           { $d['earnings'][]   = ['Other adjustments', -$diff]; }
        }

        $d['totalEarnings']   = round(array_sum(array_column($d['earnings'], 1)), 2);
        $d['totalDeductions'] = round(array_sum(array_column($d['deductions'], 1)), 2);
        $d['afterLop']        = round($d['ctc'] - array_sum(array_column($d['adjust'], 1)), 2);
        $d['net']             = round($d['net'], 2);
        $d['words']           = LineItems::amountInWords(max(0, round($d['net'])));
        $d['monthLabel']      = $d['month'] ? date('F Y', strtotime($d['month'])) : '';
        $d['name']            = $d['employee']['name'];
        $d['code']            = $d['employee']['code'];
        $r = trim($d['remarks']);
        $d['remarks']         = in_array(strtolower($r), ['', 'n/a', 'na', '-', 'nil'], true) ? '' : $r;
        $d['attendance']      = array_map(fn($v) => is_float($v) ? rtrim(rtrim(number_format($v, 2), '0'), '.') : (string)$v, $d['attendance']);
        return $d;
    }

    /** "BASIC" / "Others" → readable titles. */
    private static function label(string $t): string
    {
        $map = ['basic' => 'Basic', 'da' => 'Dearness allowance (DA)', 'hra' => 'House rent allowance (HRA)', 'others' => 'Other allowances',
                'pf' => 'Provident fund (PF)', 'esi' => 'ESI', 'pt' => 'Professional tax', 'professional tax' => 'Professional tax', 'tds' => 'TDS'];
        return $map[strtolower(trim($t))] ?? trim($t);
    }
}
