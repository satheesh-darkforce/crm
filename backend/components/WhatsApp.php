<?php

namespace backend\components;

use backend\models\Lead;
use backend\models\WhatsappMessage;
use Yii;

/**
 * WhatsApp Business Cloud API (Meta) — sending messages, reading approved
 * templates and checking the connection. Credentials come from
 * Settings → Company Settings → WhatsApp (access token and app secret are
 * stored encrypted).
 *
 * Replies and delivery ticks arrive at WhatsappWebhookController.
 */
class WhatsApp
{
    public const DEFAULT_API_VERSION = 'v21.0';
    private const GRAPH = 'https://graph.facebook.com/';

    /** Settings keys used by the WhatsApp tab. */
    public const TEXT_KEYS   = ['wa.phoneNumberId', 'wa.businessAccountId', 'wa.displayNumber', 'wa.apiVersion', 'wa.verifyToken', 'wa.countryCode'];
    public const SECRET_KEYS = ['wa.accessToken', 'wa.appSecret'];

    /** Free-form messages are only allowed this long after the client's last message (WhatsApp rule). */
    public const SESSION_HOURS = 24;

    public static function isConfigured(): bool
    {
        return Settings::get('wa.phoneNumberId') !== null && Settings::has('wa.accessToken');
    }

    public static function apiVersion(): string
    {
        $v = (string)Settings::get('wa.apiVersion', self::DEFAULT_API_VERSION);
        return preg_match('/^v\d+\.\d+$/', $v) ? $v : self::DEFAULT_API_VERSION;
    }

    /**
     * Digits with country code, e.g. "098765 43210" → "919876543210".
     * Returns null when it cannot be a phone number.
     */
    public static function normalizePhone(?string $raw): ?string
    {
        $d = preg_replace('/\D+/', '', (string)$raw);
        if ($d === '') {
            return null;
        }
        $cc = preg_replace('/\D+/', '', (string)Settings::get('wa.countryCode', '91')) ?: '91';
        $d  = ltrim($d, '0');
        if (strlen($d) === 10) {
            $d = $cc . $d;
        }
        return (strlen($d) >= 11 && strlen($d) <= 15) ? $d : null;
    }

    /** The number to chat on for a lead (main contact number first). */
    public static function leadPhone(Lead $lead): ?string
    {
        foreach ([$lead->contact_no, $lead->contact_person_mobile, $lead->contact_no2] as $n) {
            if ($p = self::normalizePhone($n)) {
                return $p;
            }
        }
        return null;
    }

    /** Lead a number belongs to (latest one), for linking incoming messages. */
    public static function findLeadByPhone(string $phone): ?Lead
    {
        $last10 = substr($phone, -10);
        return Lead::find()
            ->where(['status' => [Lead::STATUS_ACTIVE, Lead::STATUS_INACTIVE]])
            ->andWhere(['or',
                ['like', 'contact_no', $last10], ['like', 'contact_no2', $last10], ['like', 'contact_person_mobile', $last10],
                // numbers saved with spaces, e.g. "98765 43210"
                ['like', new \yii\db\Expression("REPLACE(REPLACE(contact_no, ' ', ''), '-', '')"), $last10],
            ])
            ->orderBy(['id' => SORT_DESC])
            ->one();
    }

    /** Whether free text may be sent now (client wrote within the last 24 hours). */
    public static function sessionOpen(string $phone): bool
    {
        $last = WhatsappMessage::find()->where(['phone' => $phone, 'direction' => WhatsappMessage::DIR_IN])->max('created_at');
        return $last !== null && strtotime($last) > time() - self::SESSION_HOURS * 3600;
    }

    // ── Sending ──────────────────────────────────────────────────────────────

    public static function sendText(string $to, string $text, ?int $leadId): WhatsappMessage
    {
        return self::send($to, $leadId, 'text', $text, null, [
            'type' => 'text',
            'text' => ['preview_url' => true, 'body' => $text],
        ]);
    }

    /**
     * @param string[] $params values for {{1}}, {{2}}… in the template body
     * @param string   $preview the body with the values filled in, kept as history
     */
    public static function sendTemplate(string $to, string $name, string $language, array $params, string $preview, ?int $leadId): WhatsappMessage
    {
        $template = ['name' => $name, 'language' => ['code' => $language]];
        if ($params) {
            $template['components'] = [[
                'type'       => 'body',
                'parameters' => array_map(fn($p) => ['type' => 'text', 'text' => (string)$p], array_values($params)),
            ]];
        }
        return self::send($to, $leadId, 'template', $preview, $name, ['type' => 'template', 'template' => $template]);
    }

    /** Calls the API and records the message (status "failed" with the reason when WhatsApp refuses it). */
    private static function send(string $to, ?int $leadId, string $type, string $body, ?string $template, array $payload): WhatsappMessage
    {
        $msg = new WhatsappMessage([
            'lead_id'    => $leadId,
            'phone'      => $to,
            'direction'  => WhatsappMessage::DIR_OUT,
            'msg_type'   => $type,
            'body'       => $body,
            'template'   => $template,
            'status'     => 'sent',
            'is_read'    => 1,
            'created_by' => Yii::$app->has('user') && !Yii::$app->user->isGuest ? (int)Yii::$app->user->id : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if (!self::isConfigured()) {
            $msg->status = 'failed';
            $msg->error  = 'WhatsApp is not connected. Add the keys in Settings → Company Settings → WhatsApp.';
        } else {
            [$ok, $res] = self::api('POST', Settings::get('wa.phoneNumberId') . '/messages',
                ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to] + $payload);
            if ($ok && !empty($res['messages'][0]['id'])) {
                $msg->wa_id = $res['messages'][0]['id'];
            } else {
                $msg->status = 'failed';
                $msg->error  = self::explainError($res);
            }
        }
        $msg->save(false);
        return $msg;
    }

    // ── Templates & connection check ─────────────────────────────────────────

    /**
     * Approved message templates: [['name', 'language', 'body', 'params' => n], …].
     * Cached for 10 minutes.
     */
    public static function templates(bool $refresh = false): array
    {
        $waba = Settings::get('wa.businessAccountId');
        if (!$waba || !self::isConfigured()) {
            return [];
        }
        $key   = 'wa-templates-' . md5($waba);
        $cache = Yii::$app->has('cache') ? Yii::$app->cache : null;
        if (!$refresh && $cache && is_array($hit = $cache->get($key))) {
            return $hit;
        }
        [$ok, $res] = self::api('GET', $waba . '/message_templates?fields=name,language,status,category,components&limit=200');
        if (!$ok) {
            return [];
        }
        $out = [];
        foreach ($res['data'] ?? [] as $t) {
            if (($t['status'] ?? '') !== 'APPROVED') {
                continue;
            }
            $body = '';
            foreach ($t['components'] ?? [] as $c) {
                if (($c['type'] ?? '') === 'BODY') {
                    $body = (string)($c['text'] ?? '');
                }
            }
            preg_match_all('/\{\{(\d+)\}\}/', $body, $m);
            $out[] = [
                'name'     => (string)$t['name'],
                'language' => (string)($t['language'] ?? 'en'),
                'category' => (string)($t['category'] ?? ''),
                'body'     => $body,
                'params'   => $m[1] ? max(array_map('intval', $m[1])) : 0,
            ];
        }
        $cache?->set($key, $out, 600);
        return $out;
    }

    /** Checks the saved keys against WhatsApp: [ok, message]. */
    public static function testConnection(): array
    {
        if (!self::isConfigured()) {
            return [false, 'Save the Phone Number ID and Access Token first.'];
        }
        [$ok, $res] = self::api('GET', Settings::get('wa.phoneNumberId') . '?fields=display_phone_number,verified_name,quality_rating');
        if (!$ok) {
            return [false, self::explainError($res)];
        }
        $msg = 'Connected to ' . ($res['verified_name'] ?? 'your business') . ' (' . ($res['display_phone_number'] ?? '?') . ')'
            . (isset($res['quality_rating']) ? ', quality ' . $res['quality_rating'] : '') . '.';
        if (Settings::get('wa.businessAccountId')) {
            $msg .= ' ' . count(self::templates(true)) . ' approved template(s) found.';
        }
        return [true, $msg];
    }

    /** True when the webhook request really comes from Meta (X-Hub-Signature-256). */
    public static function validSignature(string $rawBody, ?string $header): bool
    {
        $secret = Settings::get('wa.appSecret');
        if ($secret === null) {
            return false; // without the app secret nothing can be verified, so nothing is accepted
        }
        return $header !== null && hash_equals('sha256=' . hash_hmac('sha256', $rawBody, $secret), $header);
    }

    // ── HTTP ─────────────────────────────────────────────────────────────────

    /** @return array{0: bool, 1: array} [success, decoded response] */
    private static function api(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init(self::GRAPH . self::apiVersion() . '/' . ltrim($path, '/'));
        $headers = ['Authorization: Bearer ' . Settings::get('wa.accessToken'), 'Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            Yii::warning("WhatsApp API $method $path failed: $err", __METHOD__);
            return [false, ['error' => ['message' => 'Could not reach WhatsApp: ' . $err]]];
        }
        $json = json_decode((string)$raw, true) ?: [];
        if ($code < 200 || $code >= 300) {
            Yii::warning("WhatsApp API $method $path → $code: $raw", __METHOD__);
            return [false, $json];
        }
        return [true, $json];
    }

    /** Plain-language reason for an API error. */
    public static function explainError(array $res): string
    {
        $e    = $res['error'] ?? [];
        $code = (int)($e['code'] ?? 0);
        $msg  = (string)($e['error_user_msg'] ?? $e['message'] ?? 'Unknown error from WhatsApp.');
        return match (true) {
            $code === 190            => 'The access token is invalid or has expired. Create a permanent token and save it again.',
            $code === 131047         => 'More than 24 hours since the client last wrote. Start the chat with an approved template.',
            $code === 131026         => 'This number is not on WhatsApp or cannot receive messages.',
            $code === 132001         => 'Template not found in this language. Check the template name and language.',
            $code === 131030         => 'Test mode: add this number to the allowed recipients in the Meta app first.',
            in_array($code, [10, 200], true) => 'Permission missing on the token. Give it whatsapp_business_messaging and whatsapp_business_management.',
            default                  => $msg . ($code ? " (code $code)" : ''),
        };
    }
}
