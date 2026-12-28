<?php

namespace backend\controllers;

use backend\assets\LeadAsset;
use backend\components\LeadAccess;
use backend\components\WhatsApp;
use backend\components\WhatsAppInbox;
use backend\models\Lead;
use backend\models\WhatsappMessage;
use Yii;
use yii\web\Response;

/**
 * WhatsApp inbox + chat panel for a lead (opened from the inbox, lead page, boards
 * and lists; see js/whatsapp.js). Anyone who may open the lead may chat on it.
 *
 *   index GET  ?q=&show=unread     inbox: every conversation (WhatsAppInbox)
 *   chat  GET  ?lead=ID | ?phone=N the panel (history, composer, templates)
 *   send  POST lead | phone, text | template, language, params[]
 *   poll  GET  ?lead=ID | ?phone=N &after=ID  new messages + updated ticks (every few seconds while open)
 *
 *   media     GET  ?id=MSG[&download=1]  a file on a message (photo, PDF…), from the CRM copy
 *   send-file POST lead | phone, file, caption  send a photo / document / voice note / video
 *
 * By phone: any number for people who see all leads, otherwise only numbers of their leads.
 */
class WhatsappController extends Controller
{
    private const HISTORY = 200;

    public function behaviors(): array
    {
        return parent::behaviors() + [
            'verbs' => ['class' => \yii\filters\VerbFilter::class, 'actions' => ['send' => ['POST'], 'send-file' => ['POST'], 'template-delete' => ['POST']]],
        ];
    }

    /** Inbox: every conversation, newest first (sidebar → WhatsApp). */
    public function actionIndex(): string
    {
        LeadAsset::registerFor($this->view);
        $g = Yii::$app->request;
        $q = is_string($g->get('q')) ? trim($g->get('q')) : '';
        $unread = $g->get('show') === 'unread';

        $provider = WhatsAppInbox::conversations($q, $unread, 50);
        $vars = [
            'provider'     => $provider,
            'rows'         => WhatsAppInbox::hydrate($provider->getModels()),
            'q'            => $q,
            'unread'       => $unread,
            'canChat'      => \common\components\UserAccess::checkAccess('whatsapp/chat'),
            'canAnyNumber' => WhatsAppInbox::canChatAnyNumber(),
        ];
        // The page refreshes just the list every few seconds.
        if ($g->get('partial')) {
            return $this->renderPartial('_inbox_list', $vars);
        }
        return $this->render('index', $vars + [
            'allCount'    => $unread ? (int)WhatsAppInbox::conversations($q)->getTotalCount() : (int)$provider->getTotalCount(),
            'unreadCount' => $unread ? (int)$provider->getTotalCount() : (int)WhatsAppInbox::conversations($q, true)->getTotalCount(),
            'configured'  => WhatsApp::isConfigured(),
        ]);
    }

    /** A file on a message, shown inline (photos, PDFs, audio, video) or downloaded (?download=1). */
    public function actionMedia(int $id, int $download = 0): Response
    {
        $m = WhatsappMessage::findOne($id);
        if (!$m || !$m->hasMedia() || (!WhatsAppInbox::leadForPhone((string)$m->phone) && !WhatsAppInbox::canChatAnyNumber())) {
            throw new \yii\web\NotFoundHttpException('File not found.');
        }
        $file = WhatsApp::fetchMedia($m);
        if (!$file) {
            throw new \yii\web\NotFoundHttpException('This file is no longer available from WhatsApp (files can only be fetched within 7 days of being received).');
        }
        $mime = $m->media_mime ?: 'application/octet-stream';
        // Only types a browser shows safely open inline; everything else downloads.
        $inline = !$download && preg_match('#^(image/(jpeg|png|webp|gif)|application/pdf|audio/|video/)#', $mime);
        Yii::$app->response->headers->set('X-Content-Type-Options', 'nosniff');
        Yii::$app->response->headers->set('Cache-Control', 'private, max-age=86400');
        return Yii::$app->response->sendFile($file, $m->mediaFileName(), ['mimeType' => $mime, 'inline' => (bool)$inline]);
    }

    /** Sends one file (multipart: lead | phone, file, caption). */
    public function actionSendFile(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        [$lead, $phone] = $this->target();
        if (!$phone) {
            return ['success' => false, 'message' => 'This lead has no valid mobile number.'];
        }
        if (!WhatsApp::sessionOpen($phone)) {
            return ['success' => false, 'message' => 'The client hasn\'t written in the last ' . WhatsApp::SESSION_HOURS . ' hours. WhatsApp only allows files after they reply — send a template first.'];
        }

        $up = \yii\web\UploadedFile::getInstanceByName('file');
        if (!$up || $up->error === UPLOAD_ERR_NO_FILE) {
            return ['success' => false, 'message' => 'Choose a file to send.'];
        }
        if (in_array($up->error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return ['success' => false, 'message' => 'The file is larger than this server accepts (' . ini_get('upload_max_filesize') . ').'];
        }
        if ($up->error !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'The file could not be uploaded. Please try again.'];
        }

        // Trust the file's contents, not the name or what the browser says it is.
        $mime = (string)\yii\helpers\FileHelper::getMimeType($up->tempName, null, false);
        if ($mime === 'text/plain' && strtolower((string)$up->extension) === 'csv') {
            $mime = 'text/csv';
        }
        $kind = WhatsApp::kindForMime($mime);
        if ($kind === null) {
            return ['success' => false, 'message' => 'WhatsApp does not accept this type of file. Send a photo (JPG, PNG), PDF, Word, Excel, PowerPoint, text, MP4 video or audio file.'];
        }
        $limit = WhatsApp::SEND_LIMITS[$kind]['mb'];
        if ($up->size > $limit * 1048576) {
            return ['success' => false, 'message' => ucfirst($kind === 'image' ? 'photos' : $kind . 's') . " can be at most {$limit} MB on WhatsApp."];
        }

        $name = mb_substr(trim(basename(str_replace('\\', '/', (string)$up->name))) ?: 'file', -200);
        $rel  = date('Y/m') . '/out-' . bin2hex(random_bytes(6)) . '-' . WhatsApp::safeFileName($name);
        $file = WhatsappMessage::mediaRoot() . '/' . $rel;
        \yii\helpers\FileHelper::createDirectory(dirname($file));
        if (!$up->saveAs($file)) {
            return ['success' => false, 'message' => 'Could not save the file. Please try again.'];
        }

        $caption = mb_substr(trim((string)Yii::$app->request->post('caption', '')), 0, 1024);
        $msg = WhatsApp::sendMedia($phone, $file, $mime, $name, $caption, $lead?->id);
        return [
            'success' => $msg->status !== 'failed',
            'message' => $msg->status === 'failed' ? $msg->error : 'Sent.',
            'html'    => $this->renderPartial('_message', ['m' => $msg]),
            'last'    => (int)$msg->id,
        ];
    }

    /** Templates: every template on the WhatsApp account with its review status. */
    public function actionTemplates(): string
    {
        LeadAsset::registerFor($this->view);
        [$ok, $list] = WhatsApp::allTemplates();
        return $this->render('templates', [
            'templates' => $ok ? $list : [],
            'error'     => $ok ? null : $list,
            'canCreate' => \common\components\UserAccess::checkAccess('whatsapp/template-create'),
        ]);
    }

    /** New template: the form, then submit it to WhatsApp for review. */
    public function actionTemplateCreate(): string|Response
    {
        LeadAsset::registerFor($this->view);
        $form = ['name' => '', 'language' => 'en', 'category' => 'UTILITY', 'header' => '', 'body' => '', 'examples' => [], 'footer' => '', 'buttons' => []];
        $errors = [];

        if (Yii::$app->request->isPost) {
            $p   = (array)Yii::$app->request->post('Template', []);
            $str = fn($k) => is_string($p[$k] ?? null) ? trim($p[$k]) : '';
            $list = fn($k) => array_values(array_filter(array_map(fn($v) => is_string($v) ? trim($v) : '', (array)($p[$k] ?? [])), fn($v) => $v !== ''));
            $form = [
                'name'     => strtolower(preg_replace('/[\s-]+/', '_', $str('name'))),
                'language' => $str('language'),
                'category' => $str('category'),
                'header'   => $str('header'),
                'body'     => str_replace("\r\n", "\n", $str('body')),
                'examples' => array_map(fn($v) => is_string($v) ? trim($v) : '', (array)($p['examples'] ?? [])),
                'footer'   => $str('footer'),
                'buttons'  => $list('buttons'),
            ];
            $errors = $this->templateErrors($form);
            if (!$errors) {
                [$ok, $msg] = WhatsApp::createTemplate($form);
                if ($ok) {
                    Yii::$app->session->setFlash('success', $msg);
                    return $this->redirect(['templates']);
                }
                $errors[] = 'WhatsApp did not accept the template: ' . $msg;
            }
        }

        return $this->render('template-form', ['form' => $form, 'errors' => $errors, 'configured' => WhatsApp::isConfigured()]);
    }

    /** Deletes one template (POST name, id). */
    public function actionTemplateDelete(): Response
    {
        $r = Yii::$app->request;
        $name = (string)$r->post('name', '');
        $id   = (string)$r->post('id', '');
        if (!preg_match('/^[a-z0-9_]{1,512}$/', $name) || !ctype_digit($id)) {
            Yii::$app->session->setFlash('error', 'Unknown template.');
        } else {
            [$ok, $msg] = WhatsApp::deleteTemplate($name, $id);
            Yii::$app->session->setFlash($ok ? 'success' : 'error', $ok ? $msg : 'Could not delete: ' . $msg);
        }
        return $this->redirect(['templates']);
    }

    /** What is wrong with a new template (WhatsApp's own rules, checked before sending). */
    private function templateErrors(array &$f): array
    {
        $e = [];
        if (!preg_match('/^[a-z0-9_]{1,512}$/', $f['name'])) {
            $e[] = 'Name: use only small letters, numbers and underscores, e.g. site_visit_reminder.';
        }
        if (!isset(WhatsApp::TEMPLATE_LANGUAGES[$f['language']])) { $e[] = 'Choose a language.'; }
        if (!isset(WhatsApp::TEMPLATE_CATEGORIES[$f['category']])) { $e[] = 'Choose a category.'; }
        if (mb_strlen($f['header']) > 60) { $e[] = 'Header: at most 60 characters.'; }
        if (str_contains($f['header'], '{{')) { $e[] = 'Header: placeholders like {{1}} are only allowed in the message.'; }
        if (mb_strlen($f['footer']) > 60) { $e[] = 'Footer: at most 60 characters.'; }
        if (str_contains($f['footer'], '{{')) { $e[] = 'Footer: placeholders like {{1}} are only allowed in the message.'; }

        $body = $f['body'];
        if ($body === '') {
            $e[] = 'Write the message.';
        } elseif (mb_strlen($body) > 1024) {
            $e[] = 'Message: at most 1024 characters.';
        } else {
            preg_match_all('/\{\{(\d+)\}\}/', $body, $m);
            $nums = array_map('intval', $m[1]);
            $n = $nums ? max($nums) : 0;
            $used = array_values(array_unique($nums));
            sort($used);
            if ($nums && $used !== range(1, $n)) {
                $e[] = 'Message: number the placeholders in order — {{1}}, {{2}}, {{3}} — without skipping any.';
            }
            if (preg_match('/^\s*\{\{\d+\}\}|\{\{\d+\}\}[\s.!?]*$/', $body)) {
                $e[] = 'Message: WhatsApp rejects a placeholder at the very start or end — add some words before / after it.';
            }
            if (preg_match('/\{\{(?!\d+\}\})/', $body)) {
                $e[] = 'Message: placeholders must look like {{1}} (two braces and a number).';
            }
            $f['examples'] = array_slice(array_pad($f['examples'], $n, ''), 0, $n);
            foreach ($f['examples'] as $i => $ex) {
                if ($ex === '') { $e[] = 'Give a sample value for {{' . ($i + 1) . '}} — WhatsApp needs it to review the template.'; }
            }
        }

        if (count($f['buttons']) > 3) { $e[] = 'At most 3 quick-reply buttons.'; }
        foreach ($f['buttons'] as $b) {
            if (mb_strlen($b) > 25) { $e[] = "Button “{$b}”: at most 25 characters."; }
        }
        return $e;
    }

    /**
     * Who the chat is with: [lead|null, phone|null], from ?lead=ID or ?phone=NUMBER
     * (GET or POST). A number that is not one of the user's leads needs
     * all-leads access (WhatsAppInbox::canChatAnyNumber()).
     */
    private function target(): array
    {
        $r = Yii::$app->request;
        $leadId = (int)($r->post('lead') ?? $r->get('lead', 0));
        if ($leadId > 0) {
            $lead = LeadAccess::findLead($leadId);
            return [$lead, WhatsApp::leadPhone($lead)];
        }
        $raw = (string)($r->post('phone') ?? $r->get('phone', ''));
        $phone = WhatsApp::normalizePhone($raw);
        if ($phone === null) {
            throw new \yii\web\BadRequestHttpException('Enter a valid mobile number with country code, e.g. +91 98765 43210.');
        }
        $lead = WhatsAppInbox::leadForPhone($phone);
        if (!$lead && !WhatsAppInbox::canChatAnyNumber()) {
            throw new \yii\web\NotFoundHttpException('This number is not one of your leads.');
        }
        return [$lead, $phone];
    }

    public function actionChat(): string
    {
        [$model, $phone] = $this->target();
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

        [$lead, $phone] = $this->target();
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
            $msg = WhatsApp::sendTemplate($phone, $tpl['name'], $tpl['language'], $params, $preview, $lead?->id);
        } else {
            $text = trim((string)$request->post('text', ''));
            if ($text === '') {
                return ['success' => false, 'message' => 'Type a message first.'];
            }
            if (mb_strlen($text) > 4096) {
                return ['success' => false, 'message' => 'Messages can be at most 4096 characters.'];
            }
            $msg = WhatsApp::sendText($phone, $text, $lead?->id);
        }

        return [
            'success' => $msg->status !== 'failed',
            'message' => $msg->status === 'failed' ? $msg->error : 'Sent.',
            'html'    => $this->renderPartial('_message', ['m' => $msg]),
            'last'    => (int)$msg->id,
        ];
    }

    public function actionPoll(int $after = 0): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        [, $phone] = $this->target();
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