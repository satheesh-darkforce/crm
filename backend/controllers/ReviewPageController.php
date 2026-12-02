<?php

namespace backend\controllers;

use backend\components\Reviews;
use backend\models\ReviewPage;
use backend\models\ReviewRequest;
use backend\models\ReviewSubmission;
use Yii;
use yii\web\Controller as BaseController;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Public review pages — no login (ReviewHub r.php / submit.php / go.php).
 *
 *   review-page/view?c=<slug>[&b=<branch>][&t=<request token>]   the page customers open
 *   review-page/submit   (POST JSON)                             saves a rating / review / complaint
 *   review-page/go?s=<id>&k=<hmac>                              1–3 star customer chose Google
 */
class ReviewPageController extends BaseController
{
    public $layout = false;

    public function behaviors(): array
    {
        return [
            'verbs' => ['class' => \yii\filters\VerbFilter::class, 'actions' => ['submit' => ['POST']]],
        ];
    }

    private function findPage(?string $slug): ReviewPage
    {
        $page = is_string($slug) && $slug !== '' ? ReviewPage::findOne(['slug' => $slug, 'active' => 1, 'status' => 1]) : null;
        if (!$page) {
            throw new NotFoundHttpException('This review page is not available.');
        }
        return $page;
    }

    public function actionView(): string
    {
        $req  = Yii::$app->request;
        $page = $this->findPage($req->get('c'));

        // Personal link from the CRM: greet the customer, link the review to them.
        $request = ReviewRequest::findByToken($req->get('t'));
        if ($request && (int) $request->review_page_id !== (int) $page->id) {
            $request = null;
        }
        if ($request && !$request->opened_at) {
            $request->updateAttributes(['opened_at' => date('Y-m-d H:i:s')]);
        }

        Yii::$app->response->headers->set('X-Robots-Tag', 'noindex');
        return $this->render('view', [
            'page'     => $page,
            'branch'   => Reviews::limit($req->get('b'), 80),
            'request'  => $request,
            'services' => Reviews::lines($page->services),
            'topics'   => Reviews::lines($page->topics ?: Reviews::DEFAULT_TOPICS),
        ]);
    }

    public function actionSubmit(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        $fail = function (string $msg, int $code) {
            Yii::$app->response->statusCode = $code;
            return ['ok' => false, 'error' => $msg];
        };

        $in = json_decode(Yii::$app->request->getRawBody(), true);
        if (!is_array($in)) {
            return $fail('Something went wrong. Please try again.', 400);
        }
        if (!empty($in['website'])) {
            return ['ok' => true]; // honeypot: bots fill the hidden field — pretend success, save nothing
        }
        $page = ReviewPage::findOne(['slug' => (string) ($in['slug'] ?? ''), 'active' => 1, 'status' => 1]);
        if (!$page) {
            return $fail('This review page is not available.', 404);
        }
        $rating = (int) ($in['rating'] ?? 0);
        if ($rating < 1 || $rating > 5) {
            return $fail('Please tap a star first.', 422);
        }

        $ipHash = Reviews::ipHash(Yii::$app->request->userIP);
        $recent = (int) ReviewSubmission::find()->where(['review_page_id' => $page->id, 'ip_hash' => $ipHash])
            ->andWhere(['>', 'created_at', date('Y-m-d H:i:s', time() - 3600)])->count();
        if ($recent >= 10) {
            return $fail('Thanks, we already have your feedback.', 429);
        }

        // Keep only choices offered on this page.
        $pick = function ($vals, array $allowed): ?string {
            if (!is_array($vals)) {
                return null;
            }
            $ok = array_values(array_unique(array_intersect(array_map('strval', array_filter($vals, 'is_scalar')), $allowed)));
            return $ok ? implode("\n", $ok) : null;
        };
        $isHigh  = $rating >= Reviews::HAPPY_FROM;
        $message = Reviews::limit($in['message'] ?? '', 2000);
        if (!$isHigh && mb_strlen($message) < 5) {
            return $fail('Please tell us what went wrong.', 422);
        }

        // Personal link: only for this page, and one review per link.
        $request = ReviewRequest::findByToken($in['token'] ?? null);
        if ($request && ((int) $request->review_page_id !== (int) $page->id || $request->submission_id)) {
            $request = null;
        }

        $googleUrl = Reviews::httpsUrl($page->google_url);
        $s = new ReviewSubmission();
        $s->review_page_id  = $page->id;
        $s->branch          = Reviews::limit($in['branch'] ?? '', 80) ?: null;
        $s->rating          = $rating;
        $s->services        = $pick($in['services'] ?? [], Reviews::lines($page->services));
        $s->topics          = $pick($in['topics'] ?? [], Reviews::lines($page->topics ?: Reviews::DEFAULT_TOPICS));
        $s->message         = $message ?: null;
        $s->customer_name   = Reviews::limit($in['customer_name'] ?? '', 120) ?: ($request->customer_name ?? null);
        $s->customer_phone  = preg_replace('/[^0-9+\-\s()]/', '', Reviews::limit($in['customer_phone'] ?? '', 30)) ?: ($request->customer_phone ?? null);
        $s->project_name    = Reviews::limit($in['project_name'] ?? '', 150) ?: null;
        $s->google_clicked  = ($isHigh && $googleUrl) ? 1 : 0;
        $s->status          = $isHigh ? 'resolved' : 'new'; // happy reviews need no follow-up
        $s->ip_hash         = $ipHash;
        $s->client_id       = $request->client_id ?? null;
        $s->invoice_id      = $request->invoice_id ?? null;
        $s->review_request_id = $request->id ?? null;
        $s->created_at      = date('Y-m-d H:i:s');
        if (!$s->save(false)) {
            return $fail('Something went wrong. Please try again.', 500);
        }
        if ($request) {
            $request->updateAttributes(['submission_id' => $s->id]);
        }
        if (!$isHigh) {
            Reviews::sendAlert($page, $s);
        }

        $resp = ['ok' => true];
        if ($isHigh && $googleUrl) {
            $resp['google_url'] = $googleUrl;
        } elseif (!$isHigh && $googleUrl && $page->google_for_all) {
            $resp['google_url'] = \yii\helpers\Url::to(['/review-page/go', 's' => $s->id, 'k' => Reviews::goKey((int) $s->id)], true);
        }
        return $resp;
    }

    /** Records that an unhappy customer chose to post on Google, then sends them there. */
    public function actionGo(int $s = 0, string $k = ''): Response
    {
        $sub = $s ? ReviewSubmission::findOne($s) : null;
        if (!$sub || !hash_equals(Reviews::goKey($s), $k)) {
            throw new NotFoundHttpException('Link not valid.');
        }
        $url = Reviews::httpsUrl($sub->page->google_url ?? null);
        if (!$url) {
            throw new NotFoundHttpException('Link not valid.');
        }
        $sub->updateAttributes(['google_clicked' => 1]);
        return $this->redirect($url);
    }
}
