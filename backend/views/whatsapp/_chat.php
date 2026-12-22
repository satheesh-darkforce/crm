<?php
/**
 * WhatsApp chat panel for one lead or one number, loaded into #wa-drawer (js/whatsapp.js).
 *
 * @var \yii\web\View $this
 * @var \backend\models\Lead|null $lead  null = a number that is not a lead
 * @var string|null $phone
 * @var \backend\models\WhatsappMessage[] $messages
 * @var bool  $configured
 * @var bool  $sessionOpen  client wrote in the last 24 hours (free text allowed)
 * @var array $templates    approved templates
 */

use backend\components\WhatsApp;
use common\components\UserAccess;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$last = $messages ? (int)end($messages)->id : 0;
// A chat opened by number keeps talking to that number (a lead can have several).
$byPhone = !$lead || Yii::$app->request->get('phone') !== null;
$who     = $byPhone ? ['phone' => $phone] : ['lead' => $lead->id];
$pretty  = $phone && strlen($phone) > 10 ? '+' . substr($phone, 0, -10) . ' ' . substr($phone, -10, 5) . ' ' . substr($phone, -5) : ($phone ? '+' . $phone : '');
?>
<div class="wa-chat" id="wa-chat"
     data-lead="<?= $byPhone ? 0 : (int)$lead->id ?>" data-phone="<?= $byPhone ? Html::encode($phone) : '' ?>" data-last="<?= $last ?>"
     data-poll-url="<?= Url::to(['/whatsapp/poll'] + $who) ?>"
     data-send-url="<?= Url::to(['/whatsapp/send']) ?>"
     data-session="<?= $sessionOpen ? 1 : 0 ?>">

    <div class="wa-head">
        <div class="wa-avatar"><i class="fab fa-whatsapp"></i></div>
        <div class="min-w-0">
            <?php if ($lead): ?>
                <div class="wa-title text-truncate"><?= Html::encode($lead->getProjectLabel()) ?></div>
                <div class="wa-sub text-truncate"><?= Html::encode(trim($lead->client_name . ($pretty ? ' · ' . $pretty : ''))) ?></div>
            <?php else: ?>
                <div class="wa-title text-truncate"><?= Html::encode($pretty) ?></div>
                <div class="wa-sub text-truncate">Not a lead yet</div>
            <?php endif; ?>
        </div>
        <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <?php if (!$phone): ?>
        <div class="wa-notice"><i class="fas fa-phone-slash me-1"></i>This lead has no valid mobile number. Add one on the lead to chat.</div>
    <?php elseif (!$configured): ?>
        <div class="wa-notice">
            <div class="fw-semibold mb-1"><i class="fas fa-plug me-1"></i>WhatsApp is not connected yet</div>
            Once the business number is connected, chats open and are saved right here.
            <div class="d-flex gap-2 mt-2 flex-wrap">
                <?php if (UserAccess::checkAccess('settings/company')): ?>
                    <?= Html::a('<i class="fas fa-gear me-1"></i>Connect WhatsApp', ['/settings/company', 'tab' => 'whatsapp'], ['class' => 'btn btn-success btn-sm', 'encode' => false]) ?>
                <?php endif; ?>
                <?= Html::a('<i class="fab fa-whatsapp me-1"></i>Open in WhatsApp app', 'https://wa.me/' . $phone, ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false, 'target' => '_blank', 'rel' => 'noopener']) ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="wa-thread" id="wa-thread" aria-live="polite">
        <?php if (!$messages): ?>
            <div class="wa-empty" id="wa-empty"><i class="fab fa-whatsapp"></i><div>No messages yet.</div></div>
        <?php endif; ?>
        <?php foreach ($messages as $m): ?><?= $this->render('_message', ['m' => $m]) ?><?php endforeach; ?>
    </div>

    <?php if ($phone && $configured): ?>
    <div class="wa-compose">
        <div class="wa-window small <?= $sessionOpen ? 'd-none' : '' ?>" id="wa-window">
            <i class="fas fa-clock me-1"></i>The client hasn't written in the last <?= WhatsApp::SESSION_HOURS ?> hours, so WhatsApp only allows an approved template to start the chat.
        </div>

        <?php if ($templates): ?>
        <details class="wa-templates" id="wa-templates" <?= $sessionOpen ? '' : 'open' ?>>
            <summary><i class="fas fa-file-lines me-1"></i>Send a template</summary>
            <select class="form-select form-select-sm mt-2" id="wa-tpl-select" aria-label="Template">
                <option value="">Choose a template…</option>
                <?php foreach ($templates as $t): ?>
                    <option value="<?= Html::encode($t['name']) ?>" data-language="<?= Html::encode($t['language']) ?>"
                            data-params="<?= (int)$t['params'] ?>" data-body="<?= Html::encode($t['body']) ?>">
                        <?= Html::encode(str_replace('_', ' ', $t['name'])) ?> (<?= Html::encode($t['language']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <div id="wa-tpl-params" class="mt-2"></div>
            <div class="wa-tpl-preview small d-none" id="wa-tpl-preview"></div>
            <button type="button" class="btn btn-success btn-sm mt-2 w-100 d-none" id="wa-tpl-send"><i class="fas fa-paper-plane me-1"></i>Send template</button>
        </details>
        <?php elseif (!$sessionOpen): ?>
            <div class="small text-muted mb-2">No approved templates yet.
                <?= UserAccess::checkAccess('whatsapp/template-create')
                    ? Html::a('Create one', ['/whatsapp/template-create'], ['target' => '_blank']) . ', then reopen this chat once it is approved.'
                    : 'Ask an admin to create one.' ?></div>
        <?php endif; ?>

        <form class="wa-form" id="wa-form" autocomplete="off">
            <textarea class="form-control" id="wa-text" rows="1" maxlength="4096" placeholder="Type a message"
                      <?= $sessionOpen ? '' : 'disabled' ?> aria-label="Message"></textarea>
            <button type="submit" class="wa-send" id="wa-send" <?= $sessionOpen ? '' : 'disabled' ?> aria-label="Send"><i class="fas fa-paper-plane"></i></button>
        </form>
    </div>
    <?php endif; ?>
</div>
