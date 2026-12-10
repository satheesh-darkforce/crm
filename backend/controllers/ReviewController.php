<?php

namespace backend\controllers;

use backend\assets\PageUiAsset;
use backend\components\Reviews;
use backend\models\ClientModel;
use backend\models\Invoice;
use backend\models\ReviewPage;
use backend\models\ReviewRequest;
use backend\models\ReviewSubmission;
use common\components\UserAccess;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UploadedFile;

/**
 * Reviews module (ReviewHub inside the CRM). Each action is an RBAC route:
 *
 *   review/index     overview: KPIs, monthly chart, rating breakdown, services, topics, open complaints
 *   review/feedback  all reviews & complaints with filters (+ review/view)
 *   review/update    change status / team notes on a review
 *   review/export    CSV of the filtered list
 *   review/pages     review pages: branding, services, Google link, link + QR (+ page-create / page-update / page-delete)
 *   review/request   create a personal review link for a client (client page / invoice)
 */
class ReviewController extends Controller
{
    public function beforeAction($action): bool
    {
        PageUiAsset::register($this->view);
        return parent::beforeAction($action);
    }

    // ── Overview ─────────────────────────────────────────────────────

    public function actionIndex(): string
    {
        $req     = Yii::$app->request;
        $periods = ['30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months', 'all' => 'All time'];
        $period  = isset($periods[$req->get('p')]) ? $req->get('p') : '90';
        $since   = $period === 'all' ? '1970-01-01 00:00:00' : date('Y-m-d 00:00:00', strtotime("-{$period} days"));
        $pageId  = $this->pageFilter();

        $scope = fn(): ActiveQuery => ReviewSubmission::find()->andFilterWhere(['review_page_id' => $pageId]);
        $rows  = $scope()->select(['rating', 'services', 'topics', 'google_clicked'])->andWhere(['>=', 'created_at', $since])->asArray()->all();

        $total = count($rows);
        $sum = 0; $google = 0; $dist = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]; $bySvc = []; $topics = [];
        foreach ($rows as $r) {
            $rt = (int) $r['rating'];
            $sum += $rt; $dist[$rt]++; $google += (int) $r['google_clicked'];
            foreach (Reviews::lines($r['services']) as $s) {
                $bySvc[$s] = $bySvc[$s] ?? ['n' => 0, 'sum' => 0];
                $bySvc[$s]['n']++; $bySvc[$s]['sum'] += $rt;
            }
            foreach (Reviews::lines($r['topics']) as $t) {
                $topics[$t] = ($topics[$t] ?? 0) + 1;
            }
        }
        uasort($bySvc, fn($a, $b) => $b['n'] <=> $a['n']);
        arsort($topics);

        // 12-month trend
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $months[date('Y-m', strtotime("first day of -$i month"))] = ['n' => 0, 'sum' => 0, 'low' => 0];
        }
        foreach ($scope()->select(['rating', 'created_at'])->andWhere(['>=', 'created_at', array_key_first($months) . '-01 00:00:00'])->asArray()->all() as $r) {
            $m = substr($r['created_at'], 0, 7);
            if (isset($months[$m])) {
                $months[$m]['n']++; $months[$m]['sum'] += (int) $r['rating'];
                if ((int) $r['rating'] < Reviews::HAPPY_FROM) { $months[$m]['low']++; }
            }
        }
        $chart = [
            'labels' => array_map(fn($m) => date('M y', strtotime($m . '-01')), array_keys($months)),
            'high'   => array_values(array_map(fn($m) => $m['n'] - $m['low'], $months)),
            'low'    => array_values(array_map(fn($m) => $m['low'], $months)),
            'avg'    => array_values(array_map(fn($m) => $m['n'] ? round($m['sum'] / $m['n'], 2) : null, $months)),
        ];

        $openQ = fn(): ActiveQuery => $scope()->andWhere(['<', 'rating', Reviews::HAPPY_FROM])->andWhere(['<>', 'status', 'resolved']);

        return $this->render('index', [
            'periods' => $periods, 'period' => $period, 'pageId' => $pageId, 'pages' => ReviewPage::options(),
            'total' => $total, 'avg' => $total ? $sum / $total : 0, 'happy' => $total ? ($dist[4] + $dist[5]) / $total * 100 : 0,
            'google' => $google, 'dist' => $dist, 'bySvc' => $bySvc, 'topics' => $topics, 'chart' => $chart,
            'open' => (int) $openQ()->count(),
            'latestLow' => $openQ()->with(['page', 'client'])->orderBy(['created_at' => SORT_DESC])->limit(5)->all(),
        ]);
    }

    // ── Feedback list / detail / follow-up ──────────────────────────

    public function actionFeedback(): string
    {
        [$f, $query] = $this->filteredQuery();
        $provider = new ActiveDataProvider([
            'query'      => $query->with(['page', 'client'])->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC]),
            'pagination' => ['pageSize' => 25],
            'sort'       => false,
        ]);
        $svc = [];
        foreach (ReviewPage::find()->where(['status' => 1])->andFilterWhere(['id' => $f['page'] ?: null])->select('services')->column() as $text) {
            foreach (Reviews::lines($text) as $s) { $svc[$s] = $s; }
        }
        return $this->render('feedback', ['f' => $f, 'provider' => $provider, 'services' => $svc, 'pages' => ReviewPage::options()]);
    }

    public function actionView(int $id): string
    {
        return $this->render('view', ['model' => $this->findSubmission($id)]);
    }

    public function actionUpdate(int $id): Response
    {
        if (!Yii::$app->request->isPost) {
            throw new BadRequestHttpException('POST only.');
        }
        $model = $this->findSubmission($id);
        $post  = Yii::$app->request->post('ReviewSubmission', []);
        $model->status      = is_string($post['status'] ?? null) ? $post['status'] : $model->status;
        $model->staff_notes = is_string($post['staff_notes'] ?? null) ? $post['staff_notes'] : $model->staff_notes;
        if ($model->validate(['status', 'staff_notes'])) {
            $model->updated_at = date('Y-m-d H:i:s');
            $model->updated_by = Yii::$app->user->id;
            $model->save(false, ['status', 'staff_notes', 'updated_at', 'updated_by']);
            Yii::$app->session->setFlash('success', 'Saved — status: ' . $model->getStatusLabel() . '.');
        } else {
            Yii::$app->session->setFlash('error', implode(' ', $model->getFirstErrors()));
        }
        return $this->redirect(['view', 'id' => $id]);
    }

    public function actionExport(): Response
    {
        [, $query] = $this->filteredQuery();
        $safe = fn($v) => (is_string($v) && $v !== '' && strpbrk($v[0], '=+-@') !== false) ? "'" . $v : $v; // no spreadsheet formulas
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF"); // Excel reads Indian-language text correctly
        fputcsv($fh, ['ID', 'Date', 'Review page', 'Branch / source', 'Rating', 'Service', 'Topics', 'Message', 'Customer', 'Phone', 'Project / site', 'CRM client', 'Went to Google', 'Status', 'Team notes']);
        foreach ($query->with(['page', 'client'])->orderBy(['created_at' => SORT_DESC])->each(200) as $r) {
            fputcsv($fh, array_map($safe, [
                $r->id, $r->created_at, $r->page->name ?? '', $r->branch, $r->rating,
                str_replace("\n", ', ', (string) $r->services), str_replace("\n", ', ', (string) $r->topics),
                $r->message, $r->customer_name, $r->customer_phone, $r->project_name, $r->client->client_name ?? '',
                $r->google_clicked ? 'Yes' : 'No', $r->getStatusLabel(), $r->staff_notes,
            ]));
        }
        rewind($fh);
        return Yii::$app->response->sendContentAsFile(stream_get_contents($fh), 'reviews-' . date('Y-m-d') . '.csv', ['mimeType' => 'text/csv']);
    }

    // ── Review pages (branding, Google link, QR) ────────────────────

    public function actionPages(): string
    {
        $pages = ReviewPage::find()->where(['status' => 1])->orderBy(['name' => SORT_ASC])->all();
        $stats = [];
        foreach (ReviewSubmission::find()->select(['review_page_id', 'n' => 'COUNT(*)', 'avg' => 'AVG(rating)',
                'open' => "SUM(rating < " . Reviews::HAPPY_FROM . " AND status <> 'resolved')"])->groupBy('review_page_id')->asArray()->all() as $r) {
            $stats[(int) $r['review_page_id']] = $r;
        }
        return $this->render('pages', ['pages' => $pages, 'stats' => $stats]);
    }

    public function actionPageCreate(): string|Response
    {
        $model = new ReviewPage(['color_primary' => '#1f2a44', 'color_accent' => '#3f8f5f', 'active' => 1, 'topics' => Reviews::DEFAULT_TOPICS]);
        return $this->savePage($model) ?? $this->render('page', ['model' => $model]);
    }

    public function actionPageUpdate(int $id): string|Response
    {
        $model = $this->findPage($id);
        return $this->savePage($model) ?? $this->render('page', ['model' => $model]);
    }

    public function actionPageDelete(int $id): Response
    {
        if (!Yii::$app->request->isPost) {
            throw new BadRequestHttpException('POST only.');
        }
        $model = $this->findPage($id);
        $model->updateAttributes(['status' => 0, 'active' => 0, 'slug' => $model->slug . '-deleted-' . $model->id, 'updated_at' => date('Y-m-d H:i:s')]);
        Yii::$app->session->setFlash('success', 'Review page removed. Its reviews stay in the list.');
        return $this->redirect(['pages']);
    }

    /** Saves the page form (with logo upload); returns a redirect when saved, null to re-render. */
    private function savePage(ReviewPage $model): ?Response
    {
        $req = Yii::$app->request;
        if (!$req->isPost || !$model->load($req->post())) {
            return null;
        }
        $logo = UploadedFile::getInstanceByName('logo');
        if ($logo && $logo->error === UPLOAD_ERR_OK) {
            $info  = @getimagesize($logo->tempName);
            $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
            if (!$info || !isset($types[$info[2]])) {
                $model->addError('logo_path', 'Logo must be a PNG, JPG or WebP image.');
            } elseif ($logo->size > 2 * 1024 * 1024) {
                $model->addError('logo_path', 'Logo must be smaller than 2 MB.');
            }
        }
        if ($req->post('remove_logo')) {
            $model->logo_path = null;
        }
        if ($model->hasErrors() || !$model->validate()) {
            return null;
        }
        if ($logo && $logo->error === UPLOAD_ERR_OK) {
            $dir = Yii::getAlias('@webroot/uploads/review');
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
            $name  = $model->slug . '-' . bin2hex(random_bytes(4)) . '.' . $types[getimagesize($logo->tempName)[2]];
            if (!$logo->saveAs($dir . '/' . $name)) {
                $model->addError('logo_path', 'Could not save the logo. Check that uploads/review is writable.');
                return null;
            }
            $model->logo_path = 'uploads/review/' . $name;
        }
        $isNew = $model->isNewRecord;
        $model->save(false);
        Yii::$app->session->setFlash('success', $isNew ? 'Review page created — share the link or QR code below.' : 'Review page saved.');
        return $this->redirect(['page-update', 'id' => $model->id]);
    }

    // ── Personal review link for a client ───────────────────────────

    /** POST client_id [, invoice_id, page_id, channel] → JSON {link, whatsapp, message}. */
    public function actionRequest(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $req = Yii::$app->request;
        if (!$req->isPost) {
            throw new BadRequestHttpException('POST only.');
        }
        $client = ClientModel::findOne(['id' => (int) $req->post('client_id'), 'status' => 1]);
        if (!$client) {
            return ['ok' => false, 'error' => 'Client not found.'];
        }
        $invoice = $req->post('invoice_id') ? Invoice::findOne(['id' => (int) $req->post('invoice_id'), 'client_id' => $client->id]) : null;
        $page = $req->post('page_id') ? ReviewPage::findOne(['id' => (int) $req->post('page_id'), 'status' => 1, 'active' => 1]) : ReviewPage::defaultPage();
        if (!$page) {
            return ['ok' => false, 'error' => 'Set up a review page first (Reviews → Review pages).'];
        }
        $channel = in_array($req->post('channel'), ['link', 'whatsapp', 'email'], true) ? $req->post('channel') : 'link';

        // Reuse an unused link for the same client / invoice instead of piling up new ones.
        $r = ReviewRequest::find()->where(['review_page_id' => $page->id, 'client_id' => $client->id, 'invoice_id' => $invoice->id ?? null, 'submission_id' => null, 'status' => 1])
            ->orderBy(['id' => SORT_DESC])->one();
        if (!$r) {
            $r = new ReviewRequest([
                'review_page_id' => $page->id, 'client_id' => $client->id, 'invoice_id' => $invoice->id ?? null,
                'token' => rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '='),
                'customer_name' => $client->contact_person ?: $client->client_name, 'customer_phone' => $client->phone,
                'channel' => $channel, 'status' => 1, 'created_at' => date('Y-m-d H:i:s'), 'created_by' => Yii::$app->user->id,
            ]);
            $r->save(false);
        } elseif ($r->channel !== $channel) {
            $r->updateAttributes(['channel' => $channel]);
        }
        $link  = Reviews::link($page, null, $r->token);
        $first = trim(explode(' ', (string) ($client->contact_person ?: $client->client_name))[0]);
        $msg   = 'Hi ' . $first . ', thank you for choosing ' . $page->name . '! We would love to hear how we did'
            . ($invoice ? ' on ' . ($invoice->title ?: 'your project') : '') . '. It takes less than a minute: ' . $link;
        $phone = preg_replace('/\D/', '', (string) $client->phone);
        if (strlen($phone) === 10) {
            $phone = '91' . $phone;
        }
        return [
            'ok' => true, 'link' => $link, 'message' => $msg,
            'whatsapp' => 'https://wa.me/' . ($phone !== '' ? $phone : '') . '?text=' . rawurlencode($msg),
            'opened' => (bool) $r->opened_at,
        ];
    }

    // ── Helpers ─────────────────────────────────────────────────────

    /** Optional review page filter (?page_id=) — only when there is more than one page. */
    private function pageFilter(): ?int
    {
        $id = (int) Yii::$app->request->get('page_id', 0);
        return $id > 0 ? $id : null;
    }

    /** Filters shared by the list and the CSV export (ReviewHub lib/filters.php). */
    private function filteredQuery(): array
    {
        $g = Yii::$app->request;
        $str = fn($k) => is_string($g->get($k)) ? trim($g->get($k)) : '';
        $f = ['rating' => $str('rating'), 'status' => $str('status'), 'service' => $str('service'), 'page' => $str('page_id'),
              'source' => $str('source'), 'from' => $str('from'), 'to' => $str('to'), 'q' => $str('q'), 'client' => $str('client_id')];
        $q = ReviewSubmission::find()->alias('s');
        if (ctype_digit($f['page'])) { $q->andWhere(['s.review_page_id' => (int) $f['page']]); }
        if (ctype_digit($f['client'])) { $q->andWhere(['s.client_id' => (int) $f['client']]); }
        if ($f['rating'] === 'low') { $q->andWhere(['<', 's.rating', Reviews::HAPPY_FROM]); }
        elseif ($f['rating'] === 'high') { $q->andWhere(['>=', 's.rating', Reviews::HAPPY_FROM]); }
        elseif (preg_match('/^[1-5]$/', $f['rating'])) { $q->andWhere(['s.rating' => (int) $f['rating']]); }
        if (isset(Reviews::STATUSES[$f['status']])) { $q->andWhere(['s.status' => $f['status']]); }
        elseif ($f['status'] === 'open') { $q->andWhere(['<>', 's.status', 'resolved']); }
        if ($f['service'] !== '') { $q->andWhere(['like', 's.services', $f['service']]); }
        if ($f['source'] !== '') { $q->andWhere(['s.branch' => $f['source']]); }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) { $q->andWhere(['>=', 's.created_at', $f['from'] . ' 00:00:00']); }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) { $q->andWhere(['<=', 's.created_at', $f['to'] . ' 23:59:59']); }
        if ($f['q'] !== '') {
            $q->andWhere(['or', ['like', 's.message', $f['q']], ['like', 's.customer_name', $f['q']], ['like', 's.customer_phone', $f['q']], ['like', 's.project_name', $f['q']]]);
        }
        return [$f, $q];
    }

    private function findSubmission(int $id): ReviewSubmission
    {
        $m = ReviewSubmission::find()->where(['id' => $id])->with(['page', 'client', 'invoice', 'request'])->one();
        if (!$m) {
            throw new NotFoundHttpException('Review not found.');
        }
        return $m;
    }

    private function findPage(int $id): ReviewPage
    {
        $m = ReviewPage::findOne(['id' => $id, 'status' => 1]);
        if (!$m) {
            throw new NotFoundHttpException('Review page not found.');
        }
        return $m;
    }
}
