<?php

namespace backend\components;

use backend\models\Invoice;
use backend\models\InvoiceReceipt;
use backend\models\Lead;
use backend\models\RecordNote;
use backend\models\User;
use yii\db\Query;

/**
 * Everything that happened on a lead, oldest first: lead added, follow-ups, notes,
 * converted / dropped, client added, quotations (and emails), proformas, conversion
 * to tax invoice, invoices, dispatch and payments received.
 *
 * Built from the dates the records already carry; nothing is logged separately.
 * Invoices counted are those made from this lead's quotations, plus the linked
 * client's invoices that were not made from any quotation.
 */
class LeadTimeline
{
    /**
     * @return array[] each: at (Y-m-d H:i:s), icon, tone, title, text, by (name|''), url (route array|null)
     */
    public static function build(Lead $lead): array
    {
        $ev = [];
        $add = function (?string $at, string $icon, string $tone, string $title, string $text = '', $by = null, ?array $url = null) use (&$ev) {
            if ($at === null || $at === '' || str_starts_with($at, '0000')) {
                return;
            }
            $ev[] = ['at' => $at, 'icon' => $icon, 'tone' => $tone, 'title' => $title, 'text' => $text, 'by' => (int)$by, 'url' => $url, 'n' => count($ev)];
        };
        $inr = fn($v) => '₹' . number_format((float)$v, 2);
        $id  = (int)$lead->id;

        // Lead
        $add($lead->created_date, 'bullseye', 'accent', 'Lead added',
            implode(' · ', array_filter([$lead->title, $lead->getSourceLabel() ? 'Source: ' . $lead->getSourceLabel() : ''])), $lead->created_by);

        // Follow-ups
        foreach ((new Query())->from('lead_followers')->where(['lead_id' => $id, 'status' => 1])->all() as $f) {
            $when = $f['follow_up_date'] ? Lead::formatDateTime($f['follow_up_date'] . ($f['follow_up_time'] ? ' ' . $f['follow_up_time'] : '')) : '';
            $add($f['created_date'], 'calendar-check', 'info', 'Follow-up scheduled' . ($f['subject'] ? ': ' . $f['subject'] : ''),
                implode(' · ', array_filter([$when ? 'For ' . $when : '', ($f['mode'] ? Lead::modeLabel($f['mode']) : '')])), $f['created_by']);
        }

        // Notes
        foreach ((new Query())->from('record_note')->where(['entity' => RecordNote::ENTITY_LEAD, 'entity_id' => $id, 'status' => 1])->all() as $n) {
            $edited = $n['updated_date'] && $n['updated_date'] !== $n['created_date'];
            $add($n['created_date'], 'comment-dots', 'neutral', 'Note added' . ($edited ? ' (edited later)' : ''), (string)$n['note'], $n['created_by']);
        }

        // Converted / dropped
        $add($lead->converted_date_time, 'trophy', 'success', 'Lead converted');
        $add($lead->dropped_date_time, 'ban', 'danger', 'Lead dropped', (string)$lead->reason);

        // Client
        $clientId = (int)$lead->client_id;
        if ($clientId > 0 && ($c = (new Query())->from('client')->where(['id' => $clientId])->one())) {
            $add($c['created_at'] ?? null, 'user-plus', 'accent', 'Client added: ' . ($c['company_name'] ?: $c['client_name']),
                $c['company_name'] && $c['client_name'] !== $c['company_name'] ? (string)$c['client_name'] : '', $c['created_by'] ?? null,
                ['/client/view', 'id' => $clientId]);
        }

        // Quotations
        $quotes = (new Query())->from('client_quotation')->where(['lead_id' => $id, 'status' => [1, 2]])->orderBy('id')->all();
        $quoteIds = array_map(fn($q) => (int)$q['id'], $quotes);
        foreach ($quotes as $q) {
            $add($q['created_at'], 'file-signature', 'warning', ($q['parent_id'] ? 'Quotation revised: ' : 'Quotation created: ') . $q['quote_no'],
                implode(' · ', array_filter([$inr($q['grand_total'] ?: $q['estimation_cost']), $q['project_name'], (int)$q['status'] === 2 ? 'Cancelled' : ''])),
                $q['quoted_by'], ['/client-quotation/view', 'id' => $q['id']]);
        }

        // Invoices: from this lead's quotations, plus the client's invoices not made from a quotation.
        $or = ['or'];
        if ($quoteIds) { $or[] = ['quotation_id' => $quoteIds]; }
        if ($clientId > 0) { $or[] = ['and', ['client_id' => $clientId], ['or', ['quotation_id' => null], ['quotation_id' => 0]]]; }
        $invoices = count($or) > 1 ? (new Query())->from('invoice')->where(['status' => [1, -1]])->andWhere($or)->orderBy('id')->all() : [];
        $invoiceIds = [];
        foreach ($invoices as $i) {
            $invoiceIds[(int)$i['id']] = $i['invoice_no'] ?: 'Draft #' . $i['id'];
            $no     = $invoiceIds[(int)$i['id']];
            $url    = ['/invoice/view', 'id' => $i['id']];
            $amount = $inr($i['net_total'] ?: $i['grand_total']);
            $cancel = (int)$i['invoice_status'] === 0 ? 'Now cancelled' : '';
            if ($i['converted_at'] ?? null) {
                $add($i['created_date'], 'file-invoice', 'info', 'Proforma created', $amount, $i['created_by'], $url);
                $add($i['converted_at'], 'file-invoice-dollar', 'success', 'Converted to tax invoice: ' . $no, implode(' · ', array_filter([$amount, $cancel])), $i['converted_by'], $url);
            } elseif ((int)$i['invoice_role'] === Invoice::ROLE_PROFORMA) {
                $add($i['created_date'], 'file-invoice', 'info', 'Proforma created: ' . $no, implode(' · ', array_filter([$amount, $cancel])), $i['created_by'], $url);
            } else {
                $add($i['created_date'], 'file-invoice-dollar', 'success', ((int)$i['status'] === -1 ? 'Draft invoice created: ' : 'Tax invoice created: ') . $no,
                    implode(' · ', array_filter([$amount, $cancel])), $i['created_by'], $url);
            }
            $add($i['dispatched_at'] ?? null, 'truck', 'info', 'Dispatched: ' . $no, '', $i['dispatched_by'] ?? null, $url);
        }

        // Emails sent for those quotations / invoices
        $mailOr = ['or'];
        if ($quoteIds) { $mailOr[] = ['related_type' => 'quotation', 'related_id' => $quoteIds]; }
        if ($invoiceIds) { $mailOr[] = ['related_type' => 'invoice', 'related_id' => array_keys($invoiceIds)]; }
        if (count($mailOr) > 1) {
            $quoteNo = array_column($quotes, 'quote_no', 'id');
            foreach ((new Query())->from('email_log')->where($mailOr)->all() as $m) {
                $doc = $m['related_type'] === 'quotation' ? 'Quotation ' . ($quoteNo[$m['related_id']] ?? '') : 'Invoice ' . ($invoiceIds[(int)$m['related_id']] ?? '');
                $ok  = $m['status'] === 'sent';
                $add($m['created_at'], 'envelope', $ok ? 'accent' : 'danger', $doc . ($ok ? ' emailed' : ' — email ' . ($m['status'] === 'failed' ? 'failed' : 'not sent')),
                    'To ' . $m['to_email'], $m['sent_by']);
            }
        }

        // Payments
        if ($invoiceIds) {
            foreach ((new Query())->from('invoice_receipt')->where(['invoice_id' => array_keys($invoiceIds)])->andWhere(['or', ['status' => 1], ['not', ['deleted_at' => null]]])->all() as $r) {
                $no   = $invoiceIds[(int)$r['invoice_id']];
                $text = implode(' · ', array_filter([
                    'Receipt ' . $r['receipt_no'], InvoiceReceipt::modeLabel((int)$r['payment_mode']),
                    $r['receipt_date'] ? 'Paid on ' . date('d M Y', strtotime($r['receipt_date'])) : '', 'Invoice ' . $no,
                ]));
                $add($r['created_date'], 'indian-rupee-sign', 'success', 'Payment received: ' . $inr($r['receipt_amount']), $text, $r['created_by'], ['/invoice/receipts', 'id' => $r['invoice_id']]);
                if ((int)$r['status'] !== 1) {
                    $add($r['deleted_at'], 'trash', 'danger', 'Payment removed: ' . $inr($r['receipt_amount']), 'Receipt ' . $r['receipt_no'] . ' · Invoice ' . $no, $r['deleted_by']);
                }
            }
        }

        usort($ev, fn($a, $b) => [$a['at'], $a['n']] <=> [$b['at'], $b['n']]);
        $names = User::displayNames(array_column($ev, 'by'));
        foreach ($ev as &$e) {
            $e['by'] = $names[$e['by']] ?? '';
            unset($e['n']);
        }
        return $ev;
    }
}
