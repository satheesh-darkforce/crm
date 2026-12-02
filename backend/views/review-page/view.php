<?php
/**
 * Public review page (ReviewHub r.php). Stand-alone page — no CRM layout, no login.
 *
 * @var \yii\web\View $this
 * @var \backend\models\ReviewPage $page
 * @var string $branch
 * @var \backend\models\ReviewRequest|null $request
 * @var string[] $services
 * @var string[] $topics
 */

use backend\components\Reviews;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$primary = Reviews::color($page->color_primary, '#1f2a44');
$accent  = Reviews::color($page->color_accent, '#3f8f5f');
$logo    = Reviews::logoUrl($page);
$ver     = fn(string $f) => @filemtime(Yii::getAlias('@webroot/' . $f)) ?: 1;
$first   = $request && $request->customer_name ? trim(explode(' ', $request->customer_name)[0]) : '';
$boot = [
    'slug'     => $page->slug,
    'branch'   => $branch,
    'token'    => $request->token ?? '',
    'customer' => $request ? ['name' => (string) $request->customer_name, 'phone' => (string) $request->customer_phone] : null,
    'csrf'     => Yii::$app->request->getCsrfToken(),
    'submit'   => Url::to(['/review-page/submit']),
    'services' => $services,
    'topics'   => $topics,
];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Review <?= Html::encode($page->name) ?></title>
<meta name="robots" content="noindex">
<?php if ($logo): ?><link rel="icon" href="<?= Html::encode($logo) ?>"><?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800&family=Poppins:wght@400;500;600&display=swap">
<link rel="stylesheet" href="<?= Yii::$app->request->baseUrl ?>/css/review-public.css?v=<?= $ver('css/review-public.css') ?>">
<style>:root{--brand:<?= Html::encode($primary) ?>;--accent:<?= Html::encode($accent) ?>;}</style>
</head>
<body>
<div class="sheet">
  <header>
    <?php if ($logo): ?>
      <img src="<?= Html::encode($logo) ?>" alt="<?= Html::encode($page->name) ?>" class="logo">
    <?php else: ?>
      <div class="wordmark"><?= Html::encode($page->name) ?></div>
    <?php endif; ?>
    <h1><?= $first !== '' ? 'Hi ' . Html::encode($first) . ', how' : 'How' ?> was your experience with us?</h1>
    <p>It takes less than a minute.</p>
  </header>

  <ol class="steps" aria-label="Progress">
    <li id="s1" class="on"><span class="dot">1</span><span class="t">Rate</span></li>
    <li id="s2"><span class="dot">2</span><span class="t">Review</span></li>
    <li id="s3"><span class="dot">3</span><span class="t">Done</span></li>
  </ol>

  <main>
    <form id="form" novalidate>
      <input type="text" name="website" id="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">

      <section aria-labelledby="q-rate">
        <p class="q center" id="q-rate">Tap a star to rate us</p>
        <div class="stars" role="radiogroup" aria-labelledby="q-rate" id="stars"></div>
        <p class="rate-label" id="rateLabel" aria-live="polite"></p>
      </section>

      <?php if ($services): ?>
      <section id="svcSec" hidden>
        <p class="q">What did we do for you?<small>Pick all that apply.</small></p>
        <div class="chips" id="svcChips"></div>
      </section>
      <?php endif; ?>

      <!-- 4 and 5 stars -->
      <section id="highSec" hidden>
        <p class="q">What would you like to mention?<small>Tap a topic, then finish the sentence in your own words.</small></p>
        <div class="chips" id="topicChips"></div>
        <label class="q" for="review">Your review</label>
        <textarea id="review" maxlength="2000" placeholder="What we did for you, how the work went, and how you feel about the result."></textarea>
        <label class="q" for="hName">Your name <small class="inline">(optional)</small></label>
        <input id="hName" maxlength="120" autocomplete="name">
        <button type="submit" class="btn" id="goHigh"><?= Reviews::httpsUrl($page->google_url) ? 'Copy review &amp; post on Google' : 'Send my review' ?></button>
        <?php if (Reviews::httpsUrl($page->google_url)): ?><p class="hint">We'll copy your review and open Google. Tap the stars there, then paste.</p><?php endif; ?>
      </section>

      <!-- 1 to 3 stars -->
      <section id="lowSec" hidden>
        <label class="q" for="msg">What went wrong?<small>Your message goes straight to our team, so we can put it right.</small></label>
        <textarea id="msg" maxlength="2000" placeholder="Tell us what happened."></textarea>
        <div class="grid2">
          <div><label class="q" for="lName">Your name</label><input id="lName" maxlength="120" autocomplete="name"></div>
          <div><label class="q" for="lPhone">Phone</label><input id="lPhone" type="tel" maxlength="30" autocomplete="tel" inputmode="tel"></div>
        </div>
        <label class="q" for="lProject">Project or site <small class="inline">(optional)</small></label>
        <input id="lProject" maxlength="150" placeholder="e.g. Terrace lawn at Whitefield">
        <button type="submit" class="btn" id="goLow">Send to our team</button>
      </section>
    </form>

    <section id="doneSec" class="finish" hidden aria-live="polite">
      <div class="badge" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>
      <h2 id="doneTitle">Thank you</h2>
      <p id="doneText"></p>
      <div id="copyWrap" hidden>
        <div class="copybox" id="copybox"></div>
        <button type="button" class="btn ghost" id="copyAgain">Copy again</button>
      </div>
      <a class="btn" id="googleBtn" href="#" hidden>Open Google</a>
      <a class="small-link" id="googleLow" href="#" hidden>Prefer to post a review on Google?</a>
    </section>
  </main>
  <footer><?= Html::encode($page->tagline ?: $page->name) ?></footer>
</div>
<div class="toast" id="toast" role="status" hidden></div>
<script>window.RH = <?= Json::htmlEncode($boot) ?>;</script>
<script src="<?= Yii::$app->request->baseUrl ?>/js/review-public.js?v=<?= $ver('js/review-public.js') ?>"></script>
</body>
</html>
