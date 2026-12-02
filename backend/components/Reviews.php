<?php

namespace backend\components;

use backend\models\ReviewPage;
use backend\models\ReviewSubmission;
use Yii;
use yii\helpers\Html;
use yii\helpers\Url;

/**
 * Shared rules of the Reviews module (ported from ReviewHub lib/bootstrap.php):
 * statuses, default topics, list / colour / URL helpers, public links and the
 * 1–3 star alert e-mail.
 */
class Reviews
{
    public const STATUSES = ['new' => 'New', 'contacted' => 'Contacted', 'resolved' => 'Resolved'];
    public const STATUS_TONES = ['new' => 'danger', 'contacted' => 'warning', 'resolved' => 'success'];

    public const DEFAULT_TOPICS = "Quality of work\nCompleted on time\nDesign & planning\nInstallation team\nMaterials used\nCommunication\nBudget & pricing\nAfter-sales support";

    /** Rating at or above which the customer is sent to Google (ReviewHub: 4). */
    public const HAPPY_FROM = 4;

    /** Non-empty trimmed lines of a text block. */
    public static function lines(?string $text): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $l) {
            $l = trim($l);
            if ($l !== '' && !in_array($l, $out, true)) {
                $out[] = mb_substr($l, 0, 80);
            }
        }
        return $out;
    }

    public static function limit($s, int $max): string
    {
        return mb_substr(trim(is_scalar($s) ? (string) $s : ''), 0, $max);
    }

    public static function color(?string $c, string $fallback): string
    {
        return is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : $fallback;
    }

    /** https:// URL or null. */
    public static function httpsUrl(?string $u): ?string
    {
        $u = trim((string) $u);
        return $u !== '' && preg_match('#^https://#i', $u) && filter_var($u, FILTER_VALIDATE_URL) ? $u : null;
    }

    /** Public review link (absolute), optionally for a branch / source or a personal request token. */
    public static function link(ReviewPage $page, ?string $branch = null, ?string $token = null): string
    {
        $params = ['/review-page/view', 'c' => $page->slug];
        if ($branch !== null && $branch !== '') {
            $params['b'] = $branch;
        }
        if ($token !== null && $token !== '') {
            $params['t'] = $token;
        }
        return Url::to($params, true);
    }

    /** Logo URL for a page ('' when none). Paths are relative to backend/web. */
    public static function logoUrl(ReviewPage $page): string
    {
        $p = trim((string) $page->logo_path);
        if ($p === '' || !is_file(Yii::getAlias('@webroot/' . ltrim($p, '/')))) {
            return '';
        }
        return Yii::getAlias('@web/' . ltrim($p, '/'));
    }

    /** HMAC so the "Post on Google" link for unhappy customers cannot be forged. */
    public static function goKey(int $submissionId): string
    {
        return substr(hash_hmac('sha256', 'go' . $submissionId, self::secret()), 0, 20);
    }

    public static function ipHash(?string $ip): string
    {
        return hash('sha256', (string) $ip . self::secret());
    }

    private static function secret(): string
    {
        return (string) (Yii::$app->request->cookieValidationKey ?? 'reviews');
    }

    public static function starsHtml(int $rating): string
    {
        $out = '<span class="rv-stars" title="' . $rating . ' / 5" aria-label="' . $rating . ' out of 5 stars">';
        for ($i = 1; $i <= 5; $i++) {
            $out .= '<i class="fa' . ($i <= $rating ? 's' : 'r') . ' fa-star' . ($rating <= 3 ? ' low' : '') . '"></i>';
        }
        return $out . '</span>';
    }

    /** E-mail the page's alert address about a 1–3 star rating (failures are logged, never thrown). */
    public static function sendAlert(ReviewPage $page, ReviewSubmission $s): void
    {
        $to = trim((string) $page->alert_email);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $rows = [
            'Rating'   => $s->rating . ' / 5',
            'Customer' => $s->customer_name ?: 'Not given',
            'Phone'    => $s->customer_phone ?: 'Not given',
            'Service'  => $s->services ? str_replace("\n", ', ', $s->services) : '–',
            'Project'  => $s->project_name ?: '–',
            'Source'   => $s->branch ?: '–',
        ];
        $body = '<p>New ' . (int) $s->rating . '-star feedback for <b>' . Html::encode($page->name) . '</b>.</p><table cellpadding="4">';
        foreach ($rows as $k => $v) {
            $body .= '<tr><td><b>' . $k . '</b></td><td>' . Html::encode($v) . '</td></tr>';
        }
        $body .= '</table><p><b>Message</b><br>' . nl2br(Html::encode((string) $s->message)) . '</p>'
            . '<p>' . Html::a('Open in the CRM', Url::to(['/review/view', 'id' => $s->id], true)) . '</p>';
        try {
            $from = Yii::$app->params['senderEmail'] ?? (Yii::$app->params['adminEmail'] ?? 'no-reply@localhost');
            Yii::$app->mailer->compose()
                ->setFrom([$from => (Yii::$app->params['senderName'] ?? $page->name)])
                ->setTo($to)
                ->setSubject((int) $s->rating . '-star feedback: ' . $page->name)
                ->setHtmlBody($body)
                ->send();
        } catch (\Throwable $e) {
            Yii::error('Review alert mail failed for #' . $s->id . ': ' . $e->getMessage(), __METHOD__);
        }
    }
}
