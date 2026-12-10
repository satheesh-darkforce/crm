<?php

namespace backend\controllers;

use backend\assets\PageUiAsset;
use backend\components\Mailbox;
use backend\models\ClientModel;
use backend\models\ClientQuotation;
use backend\models\EmailLog;
use backend\models\Invoice;
use common\components\UserAccess;
use Yii;
use yii\data\ActiveDataProvider;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UploadedFile;

/**
 * Emails with the document attached + mail history. RBAC routes:
 *
 *   mail/send     compose & send for an invoice / quotation / client (also needs view
 *                 access to that invoice or quotation)
 *   mail/index    mail history (+ mail/view, mail/attachment)
 */
class MailController extends Controller
{
    public function beforeAction($action): bool
    {
        PageUiAsset::register($this->view);
        return parent::beforeAction($action);
    }

    /** Compose + send: mail/send?type=invoice|quotation|client&id=…&purpose=send|reminder|follow_up|custom */
    public function actionSend(string $type, int $id, string $purpose = 'send'): string|Response
    {
        [$doc, $client, $inv, $q] = $this->resolve($type, $id);
        $templates = Mailbox::templates($type);
        if (!isset($templates[$purpose])) {
            $purpose = array_key_first($templates);
        }
        $vars = Mailbox::vars($inv, $q, $client);
        $req = Yii::$app->request;
        $form = [
            'to'      => $client && filter_var($client->email_id, FILTER_VALIDATE_EMAIL) ? $client->email_id : '',
            'cc'      => '',
            'subject' => Mailbox::fill($templates[$purpose]['subject'], $vars),
            'body'    => Mailbox::fill($templates[$purpose]['body'], $vars),
            'attach'  => $type !== 'client',
        ];
        $errors = [];

        if ($req->isPost) {
            $p = $req->post('Mail', []);
            $str = fn($k) => is_string($p[$k] ?? null) ? trim($p[$k]) : '';
            $form = ['to' => $str('to'), 'cc' => $str('cc'), 'subject' => $str('subject'), 'body' => $str('body'), 'attach' => !empty($p['attach'])];
            $purpose = is_string($p['purpose'] ?? null) && isset($templates[$p['purpose']]) ? $p['purpose'] : $purpose;

            [$to, $e1] = Mailbox::parseAddresses($form['to']);
            [$cc, $e2] = Mailbox::parseAddresses($form['cc']);
            if (!$to) { $errors[] = $e1 ?: 'Enter at least one email address to send to.'; }
            if ($e2) { $errors[] = $e2; }
            if ($form['subject'] === '') { $errors[] = 'Enter a subject.'; }
            if (mb_strlen($form['body']) < 5) { $errors[] = 'Write the message.'; }
            $uploads = array_values(array_filter(UploadedFile::getInstancesByName('files'), fn($u) => $u->error !== UPLOAD_ERR_NO_FILE));
            if (count($uploads) > Mailbox::MAX_FILES) { $errors[] = 'Attach at most ' . Mailbox::MAX_FILES . ' extra files.'; }
            foreach ($uploads as $u) {
                if ($u->error !== UPLOAD_ERR_OK) { $errors[] = 'Could not upload ' . $u->name . '.'; continue; }
                if (!in_array(strtolower($u->extension), Mailbox::ALLOWED_EXT, true)) { $errors[] = $u->name . ': this file type cannot be attached.'; }
                if ($u->size > Mailbox::MAX_FILE_MB * 1024 * 1024) { $errors[] = $u->name . ' is larger than ' . Mailbox::MAX_FILE_MB . ' MB.'; }
            }

            if (!$errors) {
                $files = [];
                if ($form['attach'] && $type !== 'client') {
                    try {
                        [$name, $bytes] = $type === 'invoice'
                            ? Yii::$app->createControllerByID('invoice')->pdfFor($inv)
                            : Yii::$app->createControllerByID('client-quotation')->pdfFor($q);
                        $files[] = ['name' => $name, 'content' => $bytes, 'type' => 'application/pdf'];
                    } catch (\Throwable $e) {
                        Yii::error('PDF for email failed: ' . $e->getMessage(), __METHOD__);
                        $errors[] = 'Could not create the PDF to attach. Try again, or untick "Attach the PDF".';
                    }
                }
                if (!$errors) {
                    $log = Mailbox::send([
                        'to' => $to, 'cc' => $cc, 'subject' => $form['subject'], 'body' => $form['body'],
                        'related_type' => $type, 'related_id' => $id, 'client_id' => $client->id ?? null, 'purpose' => $purpose,
                        'files' => $files, 'uploads' => $uploads,
                    ]);
                    if ($log->status === 'failed') {
                        Yii::$app->session->setFlash('error', 'The email was not sent: ' . $log->error . ' It is saved in the mail history.');
                    } elseif ($log->status === 'saved') {
                        Yii::$app->session->setFlash('warning', 'Email is not set up yet, so the message was only saved on the server (Settings → Company → Email).');
                    } else {
                        Yii::$app->session->setFlash('success', 'Email sent to ' . $log->to_email . '.');
                    }
                    return $this->redirect($this->backUrl($type, $id));
                }
            }
        }

        return $this->render('send', [
            'type' => $type, 'id' => $id, 'doc' => $doc, 'client' => $client, 'purpose' => $purpose,
            'templates' => array_map(fn($t) => ['label' => $t['label'], 'subject' => Mailbox::fill($t['subject'], $vars), 'body' => Mailbox::fill($t['body'], $vars)], $templates),
            'form' => $form, 'errors' => $errors, 'history' => EmailLog::forDocument($type, $id, 10),
            'backUrl' => $this->backUrl($type, $id), 'configured' => Mailbox::isConfigured(),
        ]);
    }

    public function actionIndex(): string
    {
        $g = Yii::$app->request;
        $str = fn($k) => is_string($g->get($k)) ? trim($g->get($k)) : '';
        $f = ['q' => $str('q'), 'status' => $str('status'), 'type' => $str('type'), 'purpose' => $str('purpose'), 'from' => $str('from'), 'to' => $str('to'), 'client' => $str('client_id')];
        $query = EmailLog::find()->with(['client', 'sender']);
        if (isset(EmailLog::STATUSES[$f['status']])) { $query->andWhere(['status' => $f['status']]); }
        if (in_array($f['type'], ['invoice', 'quotation', 'client'], true)) { $query->andWhere(['related_type' => $f['type']]); }
        if (isset(EmailLog::PURPOSES[$f['purpose']])) { $query->andWhere(['purpose' => $f['purpose']]); }
        if (ctype_digit($f['client'])) { $query->andWhere(['client_id' => (int) $f['client']]); }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) { $query->andWhere(['>=', 'created_at', $f['from'] . ' 00:00:00']); }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) { $query->andWhere(['<=', 'created_at', $f['to'] . ' 23:59:59']); }
        if ($f['q'] !== '') { $query->andWhere(['or', ['like', 'to_email', $f['q']], ['like', 'subject', $f['q']], ['like', 'cc', $f['q']]]); }
        $provider = new ActiveDataProvider(['query' => $query->orderBy(['id' => SORT_DESC]), 'pagination' => ['pageSize' => 25], 'sort' => false]);
        return $this->render('index', ['provider' => $provider, 'f' => $f]);
    }

    public function actionView(int $id): string
    {
        return $this->render('view', ['model' => $this->findLog($id)]);
    }

    /** Download a file exactly as it was attached to an email. */
    public function actionAttachment(int $id, int $n): Response
    {
        $log = $this->findLog($id);
        $a = $log->attachmentList()[$n] ?? null;
        $path = $a ? Mailbox::fileDir($log->id) . '/' . basename($a['file']) : null;
        if (!$path || !is_file($path)) {
            throw new NotFoundHttpException('File not found.');
        }
        return Yii::$app->response->sendFile($path, $a['name'], ['mimeType' => $a['type'] ?? 'application/octet-stream', 'inline' => ($a['type'] ?? '') === 'application/pdf']);
    }

    // ── helpers ──

    /** [document, client, invoice|null, quotation|null] — with view access to that document. */
    private function resolve(string $type, int $id): array
    {
        if ($type === 'invoice') {
            if (!UserAccess::checkAccess('invoice/view') && !UserAccess::checkAccess('invoice/index')) {
                throw new ForbiddenHttpException('You cannot open invoices.');
            }
            $inv = Invoice::find()->where(['id' => $id, 'status' => 1])->one();
            if (!$inv) { throw new NotFoundHttpException('Invoice not found (drafts are emailed after they are saved).'); }
            return [$inv, $inv->client, $inv, null];
        }
        if ($type === 'quotation') {
            if (!UserAccess::checkAccess('client-quotation/view')) {
                throw new ForbiddenHttpException('You cannot open quotations.');
            }
            $q = ClientQuotation::find()->where(['id' => $id])->andWhere(['<>', 'status', 0])->one();
            if (!$q) { throw new NotFoundHttpException('Quotation not found.'); }
            return [$q, $q->client, null, $q];
        }
        if ($type === 'client') {
            if (!UserAccess::checkAccess('client/view')) {
                throw new ForbiddenHttpException('You cannot open clients.');
            }
            $c = ClientModel::findOne(['id' => $id, 'status' => 1]);
            if (!$c) { throw new NotFoundHttpException('Client not found.'); }
            return [$c, $c, null, null];
        }
        throw new NotFoundHttpException('Unknown document.');
    }

    private function backUrl(string $type, int $id): array
    {
        return match ($type) {
            'invoice'   => ['/invoice/view', 'id' => $id],
            'quotation' => ['/client-quotation/view', 'id' => $id],
            default     => ['/client/view', 'id' => $id],
        };
    }

    private function findLog(int $id): EmailLog
    {
        $m = EmailLog::findOne($id);
        if (!$m) {
            throw new NotFoundHttpException('Email not found.');
        }
        return $m;
    }
}
