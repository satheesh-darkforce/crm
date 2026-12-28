<?php
/**
 * Conversation list of the WhatsApp inbox (index.php). Also returned alone
 * (?partial=1) so the page can refresh it every few seconds.
 *
 * @var \yii\web\View $this
 * @var \yii\data\ActiveDataProvider $provider
 * @var array  $rows          WhatsAppInbox::hydrate() rows
 * @var string $q
 * @var bool   $unread
 * @var bool   $canChat
 * @var bool   $canAnyNumber
 */

use backend\models\WhatsappMessage;
use yii\helpers\Html;
use yii\helpers\Url;

$when = function (string $at): string {
    $t = strtotime($at);
    if (date('Y-m-d', $t) === date('Y-m-d')) { return date('h:i a', $t); }
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) { return 'Yesterday'; }
    if ($t > strtotime('-6 days')) { return date('l', $t); }
    return date('Y', $t) === date('Y') ? date('d M', $t) : date('d/m/y', $t);
};
$ticks = ['sent' => 'fa-check', 'delivered' => 'fa-check-double', 'read' => 'fa-check-double is-read', 'failed' => 'fa-circle-exclamation is-failed'];
$pretty = fn(string $p) => strlen($p) > 10 ? '+' . substr($p, 0, -10) . ' ' . substr($p, -10, 5) . ' ' . substr($p, -5) : $p;
// Same colour for the same name every time.
$palette = ['#25d366', '#128c7e', '#34b7f1', '#7c5cff', '#f59e0b', '#ef4444', '#ec4899', '#0ea5e9'];
?>
<?php if (!$rows): ?>
    <div class="wa-list-empty">
        <i class="fab fa-whatsapp"></i>
        <div class="fw-semibold"><?= $q !== '' || $unread ? 'No conversations match' : 'No conversations yet' ?></div>
        <div class="small"><?= $q !== '' || $unread ? 'Try another search or show all chats.' : ($canAnyNumber ? 'Start one with “New chat”, or from a lead.' : 'Open a lead and use “WhatsApp” to message the client.') ?></div>
    </div>
<?php else: ?>
    <?php foreach ($rows as $r):
        /** @var WhatsappMessage|null $m */
        $m    = $r['last'];
        $lead = $r['lead'];
        $name = $lead ? ($lead->client_name ?: $lead->company_name ?: 'Lead #' . $lead->id) : $pretty($r['phone']);
        $sub  = $lead ? ($lead->company_name && $lead->company_name !== $name ? $lead->company_name : $pretty($r['phone'])) : 'Not a lead yet';
        $color = $palette[abs(crc32($name)) % count($palette)];
        $snippet = '';
        if ($m) {
            if ($m->isOutgoing()) {
                $snippet .= '<i class="fas ' . ($ticks[$m->status] ?? $ticks['sent']) . ' wa-tick-s" title="' . Html::encode(ucfirst($m->status)) . '"></i>';
            }
            $text = $m->body !== null && $m->body !== '' ? $m->body : ($m->template ? 'Template: ' . $m->template : '[' . $m->msg_type . ']');
            if ($m->hasMedia()) {
                // Like WhatsApp: an icon, then the caption or the file name.
                [$mi, $ml] = ['image' => ['fa-camera', 'Photo'], 'video' => ['fa-video', 'Video'], 'audio' => ['fa-microphone', 'Voice message']][$m->mediaKind()] ?? ['fa-file-lines', $m->mediaFileName()];
                $caption = trim(preg_replace('/^\[[^\]]+\]\s*/', '', (string)$m->body));
                $text = $caption !== '' && $caption !== $m->media_name ? $caption : $ml;
                $snippet .= '<i class="fas ' . $mi . ' wa-tick-s"></i>';
            }
            $snippet .= Html::encode(mb_strimwidth(preg_replace('/\s+/', ' ', $text), 0, 140, '…'));
        }
        $opens = $canChat && ($lead || $canAnyNumber);
        $attrs = $opens
            ? ['type' => 'button', 'class' => 'wa-row js-wa-open', 'data-url' => Url::to(['/whatsapp/chat', 'phone' => $r['phone']]), 'data-phone' => $r['phone']]
            : ['class' => 'wa-row', 'href' => 'https://wa.me/' . $r['phone'], 'target' => '_blank', 'rel' => 'noopener', 'title' => 'Open in the WhatsApp app'];
        if ($r['unread']) { $attrs['class'] .= ' has-unread'; }
    ?>
        <?= Html::beginTag($opens ? 'button' : 'a', $attrs) ?>
            <span class="wa-avatar" style="<?= $lead ? '--av:' . $color : '' ?>"><?= $lead ? Html::encode(mb_strtoupper(mb_substr(trim($name), 0, 1))) : '<i class="fas fa-user"></i>' ?></span>
            <span class="wa-main">
                <span class="wa-line">
                    <span class="wa-name"><?= Html::encode($name) ?></span>
                    <span class="wa-time"><?= $m ? Html::encode($when($m->created_at)) : '' ?></span>
                </span>
                <span class="wa-line">
                    <span class="wa-snippet"><?= $snippet ?></span>
                    <?php if ($r['unread']): ?><span class="wa-count" title="Unread"><?= $r['unread'] ?></span><?php endif; ?>
                </span>
                <span class="wa-meta<?= $lead ? '' : ' is-new' ?>"><?= $lead ? '<i class="fas fa-bullseye me-1"></i>' : '<i class="fas fa-user-plus me-1"></i>' ?><?= Html::encode($sub) ?></span>
            </span>
        <?= Html::endTag($opens ? 'button' : 'a') ?>
    <?php endforeach; ?>
    <?php if ($provider->getPagination()->getPageCount() > 1): ?>
        <div class="wa-list-pager"><?= \yii\widgets\LinkPager::widget(['pagination' => $provider->getPagination(), 'maxButtonCount' => 5]) ?></div>
    <?php endif; ?>
<?php endif; ?>
