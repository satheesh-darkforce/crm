<?php

namespace backend\components;

use backend\models\ClientModel;
use backend\models\ClientQuotation;
use backend\models\EmailLog;
use backend\models\Invoice;
use Yii;
use yii\helpers\Html;

/**
 * Emails from the CRM: invoice / quotation sending, reminders, follow-ups — with the
 * document PDF attached — and the mail history (email_log).
 *
 *   Mailbox::templates('invoice')            presets (subject + body with {placeholders})
 *   Mailbox::fill($text, $vars)              replace {placeholders}
 *   Mailbox::send([...])                     send + log; returns the EmailLog row
 */
class Mailbox
{
    public const MAX_FILES = 5;
    public const MAX_FILE_MB = 8;
    public const ALLOWED_EXT = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'];

    /** Real SMTP configured (Settings or params-local)? Otherwise mail is only saved on the server. */
    /** Where an email's attachment copies are kept — outside the web root (invoice PDFs are private). */
    public static function fileDir(int $logId): string
    {
        return Yii::getAlias('@backend/runtime/email-files/' . $logId);
    }

    public static function isConfigured(): bool
    {
        $mailer = Yii::$app->mailer;
        return !($mailer instanceof \yii\mail\BaseMailer && $mailer->useFileTransport);
    }

    /** Preset subject / body per document type. Placeholders are filled from the document. */
    public static function templates(string $type): array
    {
        $sign = "\n\nRegards,\n{sender}\n{company}\n{company_phone}";
        if ($type === 'invoice') {
            return [
                'send' => ['label' => 'Send invoice', 'subject' => 'Invoice {invoice_no} from {company}',
                    'body' => "Dear {client},\n\nPlease find attached invoice {invoice_no} dated {invoice_date} for {title}.\n\nAmount: ₹{amount}\n\nThank you for choosing {company}." . $sign],
                'reminder' => ['label' => 'Payment reminder', 'subject' => 'Payment reminder: invoice {invoice_no} ({balance} due)',
                    'body' => "Dear {client},\n\nThis is a friendly reminder that ₹{balance} is still due on invoice {invoice_no} dated {invoice_date} ({title}).\n\nThe invoice is attached for your reference. Please let us know once the payment is made, or if you have any questions." . $sign],
            ];
        }
        if ($type === 'quotation') {
            return [
                'send' => ['label' => 'Send quotation', 'subject' => 'Quotation {quote_no} — {project}',
                    'body' => "Dear {client},\n\nThank you for your interest in {company}. Please find attached our quotation {quote_no} for {project}.\n\nTotal: ₹{amount}\nValid until: {valid_until}\n\nWe would be happy to walk you through it or arrange a site visit." . $sign],
                'follow_up' => ['label' => 'Follow-up reminder', 'subject' => 'Following up: quotation {quote_no}',
                    'body' => "Dear {client},\n\nWe wanted to follow up on our quotation {quote_no} for {project} (₹{amount}), valid until {valid_until}.\n\nThe quotation is attached again for convenience. Do let us know if you would like any changes or a call to discuss." . $sign],
            ];
        }
        return ['custom' => ['label' => 'Email', 'subject' => '', 'body' => "Dear {client},\n\n" . $sign]];
    }

    /** Placeholder values for a document. */
    public static function vars(?Invoice $inv = null, ?ClientQuotation $q = null, ?ClientModel $client = null): array
    {
        $client = $client ?? $inv?->client ?? $q?->client;
        $user = Yii::$app->user->identity ?? null;
        $sender = $user ? (string) ($user->username ?? '') : '';
        if ($user && class_exists(\backend\models\Developer::class)) {
            $dev = \backend\models\Developer::findOne(['user_id' => $user->user_id]);
            if ($dev) { $sender = $dev->developer_name; }
        }
        $v = [
            '{client}' => $client ? ($client->contact_person ?: $client->client_name) : 'Customer',
            '{company}' => Company::get('name'),
            '{company_phone}' => Company::get('phone'),
            '{sender}' => $sender,
        ];
        if ($inv) {
            $v += [
                '{invoice_no}' => (string) $inv->invoice_no, '{invoice_date}' => $inv->invoice_date ? date('d M Y', strtotime($inv->invoice_date)) : '',
                '{title}' => (string) ($inv->title ?: 'your project'), '{amount}' => number_format((float) $inv->net_total, 2),
                '{balance}' => '₹' . number_format(max(0.0, $inv->getBalanceAmount()), 2),
            ];
        }
        if ($q) {
            $v += [
                '{quote_no}' => (string) $q->quote_no, '{project}' => (string) ($q->project_name ?: 'your project'),
                '{amount}' => number_format((float) ($q->grand_total ?: $q->estimation_cost), 2),
                '{valid_until}' => $q->valid_until ? date('d M Y', strtotime($q->valid_until)) : '—',
            ];
        }
        return $v;
    }

    public static function fill(string $text, array $vars): string
    {
        return strtr($text, $vars);
    }

    /** "a@x.com, b@y.com" → valid addresses (or [] + error). */
    public static function parseAddresses(?string $list): array
    {
        $out = [];
        foreach (preg_split('/[,;\s]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY) as $a) {
            if (!filter_var($a, FILTER_VALIDATE_EMAIL)) {
                return [[], 'Not a valid email address: ' . $a];
            }
            $out[strtolower($a)] = $a;
        }
        return [array_values($out), null];
    }

    /**
     * Send an email and record it in the history.
     * $o: to[], cc[], subject, body (plain text), related_type, related_id, client_id, purpose,
     *     files: [['name' => …, 'content' => bytes, 'type' => mime]]  (generated PDF)
     *     uploads: UploadedFile[]                                      (extra files)
     */
    public static function send(array $o): EmailLog
    {
        $log = new EmailLog([
            'related_type' => $o['related_type'] ?? null, 'related_id' => $o['related_id'] ?? null,
            'client_id' => $o['client_id'] ?? null, 'purpose' => $o['purpose'] ?? 'custom',
            'to_email' => implode(', ', $o['to']), 'cc' => $o['cc'] ? implode(', ', $o['cc']) : null,
            'subject' => mb_substr($o['subject'], 0, 255), 'body' => $o['body'],
            'status' => 'failed', 'sent_by' => Yii::$app->user->id ?? null, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $log->save(false); // id first: attachments are kept under fileDir(<id>)

        $dir = self::fileDir($log->id);
        @mkdir($dir, 0775, true);
        $saved = [];
        $keep = function (string $name, string $bytes, string $type) use ($dir, &$saved) {
            $safe = trim(preg_replace('~[^A-Za-z0-9._ ()-]+~', '_', $name), ' ._') ?: 'file';
            $file = count($saved) + 1 . '-' . $safe;
            file_put_contents($dir . '/' . $file, $bytes);
            $saved[] = ['name' => $name, 'file' => $file, 'size' => strlen($bytes), 'type' => $type];
        };
        foreach ($o['files'] ?? [] as $f) {
            $keep($f['name'], $f['content'], $f['type'] ?? 'application/pdf');
        }
        foreach ($o['uploads'] ?? [] as $u) {
            $keep($u->name, (string) file_get_contents($u->tempName), $u->type ?: 'application/octet-stream');
        }
        $log->attachments = $saved ? json_encode($saved, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.55;color:#222">' . nl2br(Html::encode($o['body'])) . '</div>';
        try {
            $from = Yii::$app->params['senderEmail'] ?? 'noreply@localhost';
            $msg = Yii::$app->mailer->compose()
                ->setFrom([$from => Yii::$app->params['senderName'] ?? Company::get('name')])
                ->setTo($o['to'])
                ->setSubject($log->subject)
                ->setTextBody($o['body'])
                ->setHtmlBody($html);
            if ($o['cc']) {
                $msg->setCc($o['cc']);
            }
            $reply = Company::get('email');
            if ($reply !== '' && filter_var($reply, FILTER_VALIDATE_EMAIL) && strcasecmp($reply, $from) !== 0) {
                $msg->setReplyTo($reply);
            }
            foreach ($saved as $a) {
                $msg->attach($dir . '/' . $a['file'], ['fileName' => $a['name'], 'contentType' => $a['type']]);
            }
            if (self::isConfigured()) {
                // Straight through the transport so the real reason is recorded on failure.
                Yii::$app->mailer->getTransport()->send($msg->getSymfonyEmail());
                $log->status = 'sent';
            } else {
                $msg->send(); // file transport: kept in runtime/mail
                $log->status = 'saved';
            }
        } catch (\Throwable $e) {
            Yii::error('Email #' . $log->id . ' failed: ' . $e->getMessage(), __METHOD__);
            $log->status = 'failed';
            $log->error = mb_substr(self::explainError($e->getMessage()), 0, 500);
        }
        $log->save(false, ['attachments', 'status', 'error']);
        return $log;
    }

    /** SMTP errors in plain words (shared with Settings → Send test email). */
    public static function explainError(string $msg): string
    {
        $m = strtolower($msg);
        return match (true) {
            str_contains($m, '535') || str_contains($m, 'username and password not accepted') || str_contains($m, 'authentication')
                => 'the server rejected the username or app password. For Gmail, use a 16-letter App Password, not your normal password.',
            str_contains($m, 'connection could not be established') || str_contains($m, 'timed out') || str_contains($m, 'refused')
                => 'could not reach the mail server. Check the server name and port (587 with TLS, or 465 with SSL).',
            str_contains($m, 'certificate') || str_contains($m, 'ssl')
                => 'the secure connection failed. Try port 587 with TLS.',
            default => $msg,
        };
    }
}
