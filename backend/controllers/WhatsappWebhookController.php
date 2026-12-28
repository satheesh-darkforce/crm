<?php

namespace backend\controllers;

use backend\components\Settings;
use backend\components\WhatsApp;
use backend\models\WhatsappMessage;
use Yii;
use yii\web\Response;

/**
 * Public endpoint Meta calls for WhatsApp (Callback URL: https://<your-domain>/crm/api/whatsapp-webhook).
 *
 *  GET  — one-time verification when the webhook is added in the Meta app
 *         (hub.verify_token must match Settings "wa.verifyToken").
 *  POST — incoming client messages and delivery / read statuses, signed with
 *         the app secret (X-Hub-Signature-256).
 *
 * Extends yii\web\Controller on purpose: Meta is not a logged-in user.
 */
class WhatsappWebhookController extends \yii\web\Controller
{
    public $enableCsrfValidation = false;

    public function actionIndex(): string
    {
        $request  = Yii::$app->request;
        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;

        if ($request->isGet) {
            // PHP turns "hub.mode" into "hub_mode".
            $token = (string)Settings::get('wa.verifyToken', '');
            if ($request->get('hub_mode') === 'subscribe' && $token !== '' && hash_equals($token, (string)$request->get('hub_verify_token'))) {
                return (string)$request->get('hub_challenge');
            }
            $response->statusCode = 403;
            return 'Verification failed';
        }

        $raw = $request->getRawBody();
        if (!WhatsApp::validSignature($raw, $request->headers->get('X-Hub-Signature-256'))) {
            Yii::warning('WhatsApp webhook: bad or missing signature (is the App Secret saved?)', __METHOD__);
            $response->statusCode = 401;
            return 'Bad signature';
        }

        $data = json_decode($raw, true) ?: [];
        foreach ($data['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                foreach ($value['messages'] ?? [] as $m) {
                    $this->saveIncoming($m);
                }
                foreach ($value['statuses'] ?? [] as $s) {
                    $this->saveStatus($s);
                }
            }
        }
        if ($this->fetchLater) {
            // Download received files once the 200 has gone out (WhatsApp keeps them only 7 days).
            $ids = $this->fetchLater;
            $response->on(Response::EVENT_AFTER_SEND, function () use ($ids) {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                foreach (WhatsappMessage::findAll(['id' => $ids]) as $msg) {
                    try {
                        WhatsApp::fetchMedia($msg);
                    } catch (\Throwable $e) {
                        Yii::warning('WhatsApp media fetch failed: ' . $e->getMessage(), __METHOD__);
                    }
                }
            });
        }
        return 'OK'; // always 200, or Meta keeps retrying
    }

    /** Ids of received messages whose files are downloaded after the response. */
    private array $fetchLater = [];

    private function saveIncoming(array $m): void
    {
        $waId = (string)($m['id'] ?? '');
        if ($waId === '' || WhatsappMessage::find()->where(['wa_id' => $waId])->exists()) {
            return; // Meta may deliver the same event twice
        }
        $phone = WhatsApp::normalizePhone($m['from'] ?? '') ?? preg_replace('/\D+/', '', (string)($m['from'] ?? ''));
        $type  = (string)($m['type'] ?? 'text');
        $body  = match ($type) {
            'text'        => (string)($m['text']['body'] ?? ''),
            'button'      => (string)($m['button']['text'] ?? ''),
            'interactive' => (string)($m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '[Reply]'),
            'image', 'video', 'document', 'audio', 'sticker'
                          => '[' . ucfirst($type) . ']' . (!empty($m[$type]['caption']) ? ' ' . $m[$type]['caption'] : '')
                             . (!empty($m[$type]['filename']) ? ' ' . $m[$type]['filename'] : ''),
            'location'    => '[Location] ' . trim(($m['location']['name'] ?? '') . ' ' . ($m['location']['latitude'] ?? '') . ',' . ($m['location']['longitude'] ?? '')),
            default       => '[' . ucfirst($type) . ' message]',
        };
        $lead = WhatsApp::findLeadByPhone($phone);

        // Files: keep WhatsApp's id now; the CRM copy is downloaded after Meta has its answer.
        $media = [];
        if (in_array($type, WhatsappMessage::MEDIA_TYPES, true) && !empty($m[$type]['id'])) {
            $media = [
                'media_id'   => (string)$m[$type]['id'],
                'media_mime' => isset($m[$type]['mime_type']) ? mb_substr((string)$m[$type]['mime_type'], 0, 100) : null,
                'media_name' => isset($m[$type]['filename']) ? mb_substr((string)$m[$type]['filename'], 0, 255) : null,
            ];
        }

        $msg = new WhatsappMessage($media + [
            'lead_id'    => $lead?->id,
            'phone'      => $phone,
            'direction'  => WhatsappMessage::DIR_IN,
            'msg_type'   => $type,
            'body'       => $body,
            'wa_id'      => $waId,
            'status'     => 'received',
            'is_read'    => 0,
            'created_at' => isset($m['timestamp']) ? date('Y-m-d H:i:s', (int)$m['timestamp']) : date('Y-m-d H:i:s'),
        ]);
        $msg->save(false);
        if ($media) {
            $this->fetchLater[] = (int)$msg->id;
        }
    }

    private function saveStatus(array $s): void
    {
        $msg    = WhatsappMessage::findOne(['wa_id' => (string)($s['id'] ?? ''), 'direction' => WhatsappMessage::DIR_OUT]);
        $status = (string)($s['status'] ?? '');
        if (!$msg || !isset(WhatsappMessage::STATUS_RANK[$status])) {
            return;
        }
        if (WhatsappMessage::STATUS_RANK[$status] <= (WhatsappMessage::STATUS_RANK[$msg->status] ?? 0)) {
            return; // statuses can arrive out of order
        }
        $attrs = ['status' => $status, 'status_at' => isset($s['timestamp']) ? date('Y-m-d H:i:s', (int)$s['timestamp']) : date('Y-m-d H:i:s')];
        if ($status === 'failed') {
            $attrs['error'] = WhatsApp::explainError(['error' => $s['errors'][0] ?? []]);
        }
        $msg->updateAttributes($attrs);
    }
}
