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
    private static function send(string $to, ?int $leadId, string $type, string $body, ?string $template, array $payload, array $extra = []): WhatsappMessage
    {
        $msg = new WhatsappMessage($extra + [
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

    // ── Files (photos, PDFs, voice notes, videos) ────────────────────────────

    /**
     * What may be sent, by message kind: allowed MIME types and the size limit WhatsApp sets.
     * Anything that is not a photo / video / voice note goes as a document.
     */
    public const SEND_LIMITS = [
        'image'    => ['mimes' => ['image/jpeg', 'image/png'], 'mb' => 5],
        'video'    => ['mimes' => ['video/mp4', 'video/3gpp'], 'mb' => 16],
        'audio'    => ['mimes' => ['audio/aac', 'audio/mp4', 'audio/mpeg', 'audio/amr', 'audio/ogg'], 'mb' => 16],
        'document' => ['mimes' => [
            'application/pdf', 'text/plain', 'text/csv',
            'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ], 'mb' => 16],
    ];

    /** Message kind for a file about to be sent, or null when WhatsApp does not take that type. */
    public static function kindForMime(string $mime): ?string
    {
        foreach (self::SEND_LIMITS as $kind => $rule) {
            if (in_array($mime, $rule['mimes'], true)) {
                return $kind;
            }
        }
        return null;
    }

    /**
     * Sends a file stored at $file (already copied into WhatsappMessage::mediaRoot()):
     * uploads it to WhatsApp, then sends it as a photo / video / voice note / document.
     * The message row keeps the CRM copy so it can be opened again later.
     */
    public static function sendMedia(string $to, string $file, string $mime, string $name, string $caption, ?int $leadId): WhatsappMessage
    {
        $kind  = self::kindForMime($mime) ?? 'document';
        $label = '[' . ucfirst($kind === 'image' ? 'photo' : $kind) . '] ' . $name;
        $extra = [
            'media_mime' => $mime,
            'media_name' => $name,
            'media_size' => (int)@filesize($file),
            'media_path' => ltrim(str_replace('\\', '/', substr($file, strlen(WhatsappMessage::mediaRoot()))), '/'),
        ];

        if (!self::isConfigured()) {
            return self::send($to, $leadId, $kind, $caption !== '' ? $caption : $label, null, [], $extra);
        }
        [$ok, $res] = self::uploadMedia($file, $mime, $name);
        if (!$ok) {
            $msg = new WhatsappMessage($extra + [
                'lead_id' => $leadId, 'phone' => $to, 'direction' => WhatsappMessage::DIR_OUT, 'msg_type' => $kind,
                'body' => $caption !== '' ? $caption : $label, 'status' => 'failed', 'is_read' => 1,
                'error' => 'Could not upload the file to WhatsApp: ' . self::explainError($res),
                'created_by' => Yii::$app->has('user') && !Yii::$app->user->isGuest ? (int)Yii::$app->user->id : null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $msg->save(false);
            return $msg;
        }
        $media = ['id' => (string)$res['id']];
        if ($caption !== '' && $kind !== 'audio') {
            $media['caption'] = mb_substr($caption, 0, 1024);
        }
        if ($kind === 'document') {
            $media['filename'] = $name;
        }
        return self::send($to, $leadId, $kind, $caption !== '' ? $caption : $label, null,
            ['type' => $kind, $kind => $media], $extra + ['media_id' => (string)$res['id']]);
    }

    /** Uploads a file to WhatsApp: [ok, ['id' => media id] | error response]. */
    private static function uploadMedia(string $file, string $mime, string $name): array
    {
        $ch = curl_init(self::GRAPH . self::apiVersion() . '/' . Settings::get('wa.phoneNumberId') . '/media');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => ['messaging_product' => 'whatsapp', 'type' => $mime, 'file' => new \CURLFile($file, $mime, $name)],
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . Settings::get('wa.accessToken'), 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            return [false, ['error' => ['message' => 'Could not reach WhatsApp: ' . $err]]];
        }
        $json = json_decode((string)$raw, true) ?: [];
        if ($code < 200 || $code >= 300 || empty($json['id'])) {
            Yii::warning("WhatsApp media upload → $code: $raw", __METHOD__);
            return [false, $json];
        }
        return [true, $json];
    }

    /**
     * Makes sure the CRM has its own copy of a received file (WhatsApp keeps it only
     * 7 days): asks WhatsApp for a short-lived link, downloads, saves. Returns the path or null.
     */
    public static function fetchMedia(WhatsappMessage $m): ?string
    {
        if ($file = $m->mediaFile()) {
            return $file;
        }
        if (!$m->media_id || !self::isConfigured()) {
            return null;
        }
        [$ok, $info] = self::api('GET', rawurlencode($m->media_id));
        if (!$ok || empty($info['url'])) {
            Yii::warning('WhatsApp media ' . $m->media_id . ': no download link (' . self::explainError($info) . ')', __METHOD__);
            return null;
        }
        $ch = curl_init((string)$info['url']);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . Settings::get('wa.accessToken')],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $bytes = curl_exec($ch);
        $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($bytes === false || $code !== 200 || $bytes === '') {
            Yii::warning('WhatsApp media ' . $m->media_id . ": download failed ($code)", __METHOD__);
            return null;
        }
        $rel  = date('Y/m') . '/' . $m->id . '-' . self::safeFileName($m->mediaFileName());
        $file = WhatsappMessage::mediaRoot() . '/' . $rel;
        \yii\helpers\FileHelper::createDirectory(dirname($file));
        if (file_put_contents($file, $bytes) === false) {
            return null;
        }
        $m->updateAttributes([
            'media_path' => $rel,
            'media_size' => strlen($bytes),
            'media_mime' => $m->media_mime ?: (string)($info['mime_type'] ?? 'application/octet-stream'),
        ]);
        return $file;
    }

    /** A file name safe to keep on disk (letters, numbers, . _ -). */
    public static function safeFileName(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename($name)) ?: 'file';
        $name = mb_substr(trim($name, '._') ?: 'file', -120);
        // SECURITY: the name comes from whoever sent the message. A script or web-page name
        // (shell.php, page.html, x.phtml…) gets ".txt" so it can never run or render as code.
        if (preg_match('/\.(php\d*|phtml|phar|pht|phps|inc|cgi|pl|py|sh|bat|cmd|exe|asp|aspx|jsp|s?html?|xhtml|svgz?|js|mjs|htaccess|ini)$/i', $name)) {
            $name .= '.txt';
        }
        return $name;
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
    // ── Template management (WhatsApp → Templates page) ──────────────────────

    /** Categories a template can be created in (Meta reviews every template). */
    public const TEMPLATE_CATEGORIES = [
        'UTILITY'   => 'Utility — updates on something the client asked for (quotes, visits, invoices)',
        'MARKETING' => 'Marketing — offers, greetings, follow-ups to win business',
    ];

    /** Languages offered on the form (Meta language codes). */
    public const TEMPLATE_LANGUAGES = [
        'en' => 'English', 'en_US' => 'English (US)', 'en_GB' => 'English (UK)', 'hi' => 'Hindi',
        'kn' => 'Kannada', 'ta' => 'Tamil', 'te' => 'Telugu', 'ml' => 'Malayalam', 'mr' => 'Marathi',
    ];

    /**
     * Every template on the account, any status: [['id', 'name', 'language', 'status',
     * 'category', 'header', 'body', 'footer', 'buttons' => [labels], 'reason', 'params'], …].
     * Returns [ok, list|error message]. Not cached (the page shows live review status).
     */
    public static function allTemplates(): array
    {
        $waba = Settings::get('wa.businessAccountId');
        if (!$waba || !self::isConfigured()) {
            return [false, 'Save the WhatsApp Business Account ID and Access Token in Company Settings first.'];
        }
        [$ok, $res] = self::api('GET', $waba . '/message_templates?fields=id,name,language,status,category,components,rejected_reason&limit=200');
        if (!$ok) {
            return [false, self::explainError($res)];
        }
        $out = [];
        foreach ($res['data'] ?? [] as $t) {
            $row = ['id' => (string)($t['id'] ?? ''), 'name' => (string)($t['name'] ?? ''), 'language' => (string)($t['language'] ?? ''),
                'status' => (string)($t['status'] ?? ''), 'category' => (string)($t['category'] ?? ''),
                'header' => '', 'body' => '', 'footer' => '', 'buttons' => [],
                'reason' => ($t['rejected_reason'] ?? 'NONE') !== 'NONE' ? (string)$t['rejected_reason'] : ''];
            foreach ($t['components'] ?? [] as $c) {
                match (strtoupper((string)($c['type'] ?? ''))) {
                    'HEADER'  => $row['header'] = (string)($c['text'] ?? ('[' . ucfirst(strtolower((string)($c['format'] ?? 'media'))) . ']')),
                    'BODY'    => $row['body'] = (string)($c['text'] ?? ''),
                    'FOOTER'  => $row['footer'] = (string)($c['text'] ?? ''),
                    'BUTTONS' => $row['buttons'] = array_map(fn($b) => (string)($b['text'] ?? ''), $c['buttons'] ?? []),
                    default   => null,
                };
            }
            preg_match_all('/\{\{(\d+)\}\}/', $row['body'], $m);
            $row['params'] = $m[1] ? max(array_map('intval', $m[1])) : 0;
            $out[] = $row;
        }
        usort($out, fn($a, $b) => [$a['name'], $a['language']] <=> [$b['name'], $b['language']]);
        return [true, $out];
    }

    /**
     * Submits a new template for Meta's review. $t: name, language, category, header,
     * body (with {{1}}, {{2}}…), examples[] (one per placeholder), footer, buttons[] (quick replies).
     * Returns [ok, message].
     */
    public static function createTemplate(array $t): array
    {
        $waba = Settings::get('wa.businessAccountId');
        if (!$waba || !self::isConfigured()) {
            return [false, 'Save the WhatsApp Business Account ID and Access Token in Company Settings first.'];
        }
        $components = [];
        if ($t['header'] !== '') {
            $components[] = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $t['header']];
        }
        $body = ['type' => 'BODY', 'text' => $t['body']];
        if ($t['examples']) {
            $body['example'] = ['body_text' => [array_values($t['examples'])]];
        }
        $components[] = $body;
        if ($t['footer'] !== '') {
            $components[] = ['type' => 'FOOTER', 'text' => $t['footer']];
        }
        if ($t['buttons']) {
            $components[] = ['type' => 'BUTTONS', 'buttons' => array_map(fn($b) => ['type' => 'QUICK_REPLY', 'text' => $b], array_values($t['buttons']))];
        }
        [$ok, $res] = self::api('POST', $waba . '/message_templates', [
            'name' => $t['name'], 'language' => $t['language'], 'category' => $t['category'], 'components' => $components,
        ]);
        self::forgetTemplates();
        if (!$ok) {
            return [false, self::explainError($res)];
        }
        $status = strtoupper((string)($res['status'] ?? 'PENDING'));
        return [true, $status === 'APPROVED'
            ? "Template “{$t['name']}” is approved and ready to send."
            : "Template “{$t['name']}” was sent to WhatsApp for review (status: " . strtolower($status) . '). It can be sent once approved — usually within minutes, sometimes up to 24 hours.'];
    }

    /** Deletes one template (that name in that language, by its id). Returns [ok, message]. */
    public static function deleteTemplate(string $name, string $id): array
    {
        $waba = Settings::get('wa.businessAccountId');
        if (!$waba || !self::isConfigured()) {
            return [false, 'WhatsApp is not connected.'];
        }
        [$ok, $res] = self::api('DELETE', $waba . '/message_templates?' . http_build_query(['name' => $name, 'hsm_id' => $id]));
        self::forgetTemplates();
        return $ok ? [true, "Template “{$name}” deleted."] : [false, self::explainError($res)];
    }

    /** Drops the cached approved-template list used by the chat panel. */
    public static function forgetTemplates(): void
    {
        $waba = Settings::get('wa.businessAccountId');
        if ($waba && Yii::$app->has('cache')) {
            Yii::$app->cache->delete('wa-templates-' . md5($waba));
        }
    }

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
            in_array($code, [10, 200], true) => 'WhatsApp refused: ' . $msg . " (code $code). Check that the token has whatsapp_business_messaging and whatsapp_business_management, and that the Business Account ID belongs to the same Meta app.",
            $code === 104            => 'No access token was sent. Save the access token again in Company Settings → WhatsApp (a token saved on another server cannot be read here).',
            default                  => $msg . ($code ? " (code $code)" : ''),
        };
    }
}
