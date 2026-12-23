<?php
/**
 * WhatsApp templates — every template on the WhatsApp Business account with its
 * review status, straight from WhatsApp. Approved ones appear in the chat panel.
 *
 * @var \yii\web\View $this
 * @var array       $templates  WhatsApp::allTemplates() rows
 * @var string|null $error
 * @var bool        $canCreate
 */

use backend\components\WhatsApp;
use common\components\UserAccess;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'WhatsApp templates';
$this->params['breadcrumbs'] = [['label' => 'WhatsApp', 'url' => ['index']], 'Templates'];
$tone = ['APPROVED' => 'success', 'PENDING' => 'warning', 'IN_APPEAL' => 'warning', 'REJECTED' => 'danger', 'PAUSED' => 'secondary', 'DISABLED' => 'secondary'];
$counts = array_count_values(array_column($templates, 'status'));
$canDelete = UserAccess::checkAccess('whatsapp/template-delete');
// {{1}} placeholders highlighted in the preview.
$show = fn(string $text) => preg_replace('/\{\{(\d+)\}\}/', '<span class="wa-ph">{{$1}}</span>', nl2br(Html::encode($text)));

$this->registerCss(<<<CSS
.wa-tpls .wa-tpl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 16px; }
.wa-tpls .wa-tpl { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 14px 16px; display: flex; gap: 12px; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
.wa-tpls .wa-tpl-main { flex: 1; min-width: 0; }
.wa-tpls .wa-chatbg { background: #efeae2; border-radius: 10px; padding: 10px; margin-top: 10px; }
.wa-tpls .wa-bubble-preview { background: #fff; border-radius: 0 8px 8px 8px; padding: 7px 9px; font-size: .86rem; box-shadow: 0 1px .5px rgba(0,0,0,.13); }
.wa-tpls .wa-bubble-preview .wa-h { font-weight: 600; margin-bottom: 4px; }
.wa-tpls .wa-bubble-preview .wa-f { color: #6b7280; font-size: .8rem; margin-top: 4px; }
.wa-tpls .wa-btns { display: flex; flex-direction: column; gap: 3px; margin-top: 3px; }
.wa-tpls .wa-btns span { text-align: center; background: #fff; border-radius: 8px; padding: 5px 8px; font-size: .82rem; color: #027eb5; font-weight: 500; box-shadow: 0 1px .5px rgba(0,0,0,.13); }
.wa-ph { background: #fff3cd; border-radius: 4px; padding: 0 3px; font-family: monospace; font-size: .85em; }
CSS);
?>
<div class="ui-page wa-tpls">
    <div class="ui-head">
        <div>
            <h1>WhatsApp templates</h1>
            <div class="ui-sub"><i class="fab fa-whatsapp text-success me-1"></i>
                <?= count($templates) ?> template<?= count($templates) === 1 ? '' : 's' ?>
                <?php foreach (['APPROVED' => 'approved', 'PENDING' => 'in review', 'REJECTED' => 'rejected'] as $st => $label): ?>
                    <?php if (!empty($counts[$st])): ?> · <?= $counts[$st] ?> <?= $label ?><?php endif; ?>
                <?php endforeach; ?>
                — approved templates can start a chat with anyone, any time.
            </div>
        </div>
        <div class="d-flex gap-2">
            <?= Html::a('<i class="fas fa-arrow-left me-1"></i>Inbox', ['index'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
            <?= Html::a('<i class="fas fa-rotate me-1"></i>Refresh', ['templates'], ['class' => 'btn btn-outline-secondary btn-sm', 'encode' => false]) ?>
            <?php if ($canCreate): ?>
                <?= Html::a('<i class="fas fa-plus me-1"></i>New template', ['template-create'], ['class' => 'btn btn-success btn-sm', 'encode' => false]) ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-warning"><i class="fas fa-triangle-exclamation me-1"></i><?= Html::encode($error) ?>
            <?php if (UserAccess::checkAccess('settings/company')): ?> <?= Html::a('WhatsApp settings', ['/settings/company', 'tab' => 'whatsapp']) ?><?php endif; ?></div>
    <?php endif; ?>

    <div>
        <?php if ($templates): ?><div class="wa-tpl-grid">
            <?php foreach ($templates as $t): ?>
                <div class="wa-tpl">
                    <div class="wa-tpl-main">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-semibold"><?= Html::encode(str_replace('_', ' ', $t['name'])) ?></span>
                            <code class="small text-muted"><?= Html::encode($t['name']) ?></code>
                            <span class="ui-pill tone-<?= $tone[$t['status']] ?? 'secondary' ?>"><?= Html::encode(ucwords(strtolower(str_replace('_', ' ', $t['status'])))) ?></span>
                            <span class="small text-muted"><?= Html::encode(WhatsApp::TEMPLATE_LANGUAGES[$t['language']] ?? $t['language']) ?> · <?= Html::encode(ucfirst(strtolower($t['category']))) ?><?= $t['params'] ? ' · ' . $t['params'] . ' value' . ($t['params'] === 1 ? '' : 's') . ' to fill' : '' ?></span>
                        </div>
                        <?php if ($t['reason']): ?>
                            <div class="small text-danger mt-1"><i class="fas fa-circle-info me-1"></i>Rejected: <?= Html::encode(ucwords(strtolower(str_replace('_', ' ', $t['reason'])))) ?></div>
                        <?php endif; ?>
                        <div class="wa-chatbg"><div class="wa-bubble-preview">
                            <?php if ($t['header'] !== ''): ?><div class="wa-h"><?= Html::encode($t['header']) ?></div><?php endif; ?>
                            <div><?= $show($t['body']) ?></div>
                            <?php if ($t['footer'] !== ''): ?><div class="wa-f"><?= Html::encode($t['footer']) ?></div><?php endif; ?>
                        </div>
                        <?php if ($t['buttons']): ?>
                            <div class="wa-btns"><?php foreach ($t['buttons'] as $b): ?><span><i class="fas fa-reply me-1 small"></i><?= Html::encode($b) ?></span><?php endforeach; ?></div>
                        <?php endif; ?></div>
                    </div>
                    <?php if ($canDelete): ?>
                        <div>
                            <form method="post" action="<?= Url::to(['template-delete']) ?>" class="js-tpl-delete" data-name="<?= Html::encode($t['name']) ?>">
                                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                                <?= Html::hiddenInput('name', $t['name']) ?>
                                <?= Html::hiddenInput('id', $t['id']) ?>
                                <button class="btn btn-outline-danger btn-sm" title="Delete template"><i class="fas fa-trash"></i></button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?></div>
        <?php elseif (!$error): ?>
            <div class="gd-empty card"><i class="fas fa-file-lines"></i>No templates yet.<?= $canCreate ? ' Create one with “New template”.' : '' ?></div>
        <?php endif; ?>
    </div>
</div>
<?php
$this->registerJs(<<<JS
$('.js-tpl-delete').on('submit', function (e) {
    var form = this;
    if (form.dataset.ok) { return; }
    e.preventDefault();
    Swal.fire({
        icon: 'warning', title: 'Delete this template?',
        text: '“' + form.dataset.name + '” is removed from WhatsApp. WhatsApp does not let you reuse the same name for 30 days.',
        showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545'
    }).then(function (r) { if (r.isConfirmed) { form.dataset.ok = 1; form.submit(); } });
});
JS);
?>
