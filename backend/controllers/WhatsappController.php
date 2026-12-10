<?php

namespace backend\controllers;

use backend\components\LeadAccess;
use backend\components\WhatsApp;
use backend\models\Lead;
use backend\models\WhatsappMessage;
use Yii;
use yii\web\Response;

/**
 * WhatsApp chat panel for a lead (opened from the lead page, boards and lists;
 * see js/whatsapp.js). Anyone who may open the lead may chat on it.
 *
 *   chat  GET  ?lead=ID            the panel (history, composer, templates)
 *   send  POST lead, text | template, language, params[]
 *   poll  GET  ?lead=ID&after=ID   new messages + updated ticks (every few seconds while open)
 */
class WhatsappController extends Controller
{
    private const HISTORY = 200;

    public function behaviors(): array
    {
        return parent::behaviors() + [
            'verbs' => ['class' => \yii\filters\VerbFilter::class, 'actions' => ['send' => ['POST']]],
        ];
    }

    public function actionChat(int $lead): string
    {
        $model = LeadAccess::findLead($lead);
        $phone = WhatsApp::leadPhone($model);
        $messages = $phone ? array_reverse(WhatsappMessage::find()->where(['phone' => $phone])
            ->orderBy(['id' => SORT_DESC])->limit(self::HISTORY)->all()) : [];
        if ($phone) {
            WhatsappMessage::updateAll(['is_read' => 1], ['phone' => $phone, 'direction' => WhatsappMessage::DIR_IN, 'is_read' => 0]);
        }

        return $this->renderAjax('_chat', [
            'lead'        => $model,
            'phone'       => $phone,
            'messages'    => $messages,
            'configured'  => WhatsApp::isConfigured(),
            'sessionOpen' => $phone && WhatsApp::sessionOpen($phone),
            'templates'   => WhatsApp::templates(),
        ]);
    }

    public function actionSend(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $request = Yii::$app->request;

        $lead  = LeadAccess::findLead((int)$request->post('lead'));
        $phone = WhatsApp::leadPhone($lead);
        if (!$phone) {
            return ['success' => false, 'message' => 'This lead has no valid mobile number.'];
        }

        $template = trim((string)$request->post('template', ''));
        if ($template !== '') {
            $tpl = null;
            foreach (WhatsApp::templates() as $t) {
                if ($t['name'] === $template && $t['language'] === (string)$request->post('language')) {
                    $tpl = $t;
                }
            }
            if (!$tpl) {
                return ['success' => false, 'message' => 'That template is not approved (or no longer exists).'];
            }
            $params = array_slice(array_map(fn($p) => mb_substr(trim((string)$p), 0, 500), (array)$request->post('params', [])), 0, $tpl['params']);
            if (count(array_filter($params, fn($p) => $p !== '')) < $tpl['params']) {
                return ['success' => false, 'message' => 'Fill in every value of the template.'];
            }
            $preview = preg_replace_callback('/\{\{(\d+)\}\}/', fn($m) => $params[(int)$m[1] - 1] ?? $m[0], $tpl['body']);
            $msg = WhatsApp::sendTemplate($phone, $tpl['name'], $tpl['language'], $params, $preview, $lead->id);
        } else {
            $text = trim((string)$request->post('text', ''));
            if ($text === '') {
                return ['success' => false, 'message' => 'Type a message first.'];
            }
            if (mb_strlen($text) > 4096) {
                return ['success' => false, 'message' => 'Messages can be at most 4096 characters.'];
            }
            $msg = WhatsApp::sendText($phone, $text, $lead->id);
        }

        return [
            'success' => $msg->status !== 'failed',
            'message' => $msg->status === 'failed' ? $msg->error : 'Sent.',
            'html'    => $this->renderPartial('_message', ['m' => $msg]),
            'last'    => (int)$msg->id,
        ];
    }

    public function actionPoll(int $lead, int $after = 0): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $model = LeadAccess::findLead($lead);
        $phone = WhatsApp::leadPhone($model);
        if (!$phone) {
            return ['html' => '', 'last' => $after, 'statuses' => [], 'sessionOpen' => false];
        }
        $new = WhatsappMessage::find()->where(['phone' => $phone])->andWhere(['>', 'id', $after])->orderBy(['id' => SORT_ASC])->limit(100)->all();
        WhatsappMessage::updateAll(['is_read' => 1], ['phone' => $phone, 'direction' => WhatsappMessage::DIR_IN, 'is_read' => 0]);

        // Ticks of the latest sent messages (they change after sending).
        $statuses = WhatsappMessage::find()->select(['status', 'id'])
            ->where(['phone' => $phone, 'direction' => WhatsappMessage::DIR_OUT])
            ->andWhere(['<=', 'id', $after])->orderBy(['id' => SORT_DESC])->limit(30)->indexBy('id')->column();

        return [
            'html'        => implode('', array_map(fn($m) => $this->renderPartial('_message', ['m' => $m]), $new)),
            'last'        => $new ? (int)end($new)->id : $after,
            'statuses'    => $statuses,
            'sessionOpen' => WhatsApp::sessionOpen($phone),
        ];
    }
}
