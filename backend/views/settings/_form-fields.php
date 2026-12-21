<?php
/**
 * Company Settings → Form fields: show / hide and required per field of the
 * managed forms (backend\components\FormFields). Posted as S[ff][form][attr][show|req].
 *
 * @var string     $tab
 * @var array|null $post  posted S[] after a failed save, else null
 */

use backend\components\FormFields;
use yii\helpers\Html;

$forms = FormFields::forms();
?>
<style>
.ff-table{font-size:.86rem;margin:0}
.ff-table th{font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:var(--app-text-muted);font-weight:700;background:#f8fafc}
.ff-table td,.ff-table th{padding:.45rem .75rem;vertical-align:middle}
.ff-table .ff-col{width:110px;text-align:center}
.ff-table .form-switch{display:inline-flex;justify-content:center;padding-left:0;margin:0}
.ff-table .form-switch .form-check-input{margin-left:0;cursor:pointer}
.ff-table tr.is-hidden td:first-child{color:var(--app-text-muted);text-decoration:line-through}
.ff-locked{font-size:.8rem;color:var(--app-text-muted)}
.ff-form + .ff-form{margin-top:1rem}
.ff-head{display:flex;justify-content:space-between;align-items:center;gap:.75rem;padding:.75rem 1rem;border-bottom:1px solid var(--app-border)}
.ff-head h6{margin:0;font-weight:600}
</style>
<div class="tab-pane fade <?= $tab === 'forms' ? 'show active' : '' ?>" id="cs-forms" role="tabpanel">
    <div style="max-width:900px">
        <p class="small text-muted mb-3">
            Choose which fields each form shows and which must be filled in. A hidden field is never required, and editing a
            record keeps what is already saved in it. Fields the app depends on are always shown and required.
            Changes apply after <b>Save settings</b>.
        </p>
        <?php foreach ($forms as $fk => $cfg): ?>
        <div class="cs-card ff-form" data-ff-form="<?= $fk ?>">
            <div class="ff-head">
                <h6><i class="<?= $cfg['icon'] ?> me-2 text-muted"></i><?= Html::encode($cfg['title']) ?></h6>
                <div class="small text-nowrap">
                    <a href="#" data-ff-all="show">Show all</a> ·
                    <a href="#" data-ff-reset>Reset to default</a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table ff-table">
                    <thead><tr><th>Field</th><th class="ff-col">Show</th><th class="ff-col">Required</th></tr></thead>
                    <tbody>
                    <?php foreach ($cfg['fields'] as $attr => $f):
                        $canReq = $f['canRequire'] ?? true;
                        $def    = FormFields::defaultMode($f);
                        if ($post !== null && isset($post['ff'][$fk][$attr]) && is_array($post['ff'][$fk][$attr])) {
                            $p    = $post['ff'][$fk][$attr];
                            $mode = empty($p['show']) ? FormFields::HIDDEN : (!empty($p['req']) && $canReq ? FormFields::REQUIRED : FormFields::SHOW);
                        } else {
                            $mode = FormFields::mode($fk, $attr);
                        }
                        $name = "S[ff][$fk][$attr]";
                        $id   = "ff-$fk-" . preg_replace('/[^a-z0-9]+/i', '-', $attr); ?>
                        <tr class="<?= $mode === FormFields::HIDDEN ? 'is-hidden' : '' ?>" data-default="<?= $def ?>">
                            <td><label for="<?= $id ?>-show" class="mb-0"><?= Html::encode($f['label']) ?></label></td>
                            <td class="ff-col">
                                <input type="hidden" name="<?= $name ?>[show]" value="0">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="<?= $id ?>-show" name="<?= $name ?>[show]" value="1" data-ff-show
                                           aria-label="Show <?= Html::encode($f['label']) ?>" <?= $mode !== FormFields::HIDDEN ? 'checked' : '' ?>>
                                </div>
                            </td>
                            <td class="ff-col">
                                <?php if ($canReq): ?>
                                <input type="hidden" name="<?= $name ?>[req]" value="0">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="<?= $id ?>-req" name="<?= $name ?>[req]" value="1" data-ff-req
                                           aria-label="<?= Html::encode($f['label']) ?> is required" <?= $mode === FormFields::REQUIRED ? 'checked' : '' ?> <?= $mode === FormFields::HIDDEN ? 'disabled' : '' ?>>
                                </div>
                                <?php else: ?>
                                <span class="text-muted small" title="This field can only be shown or hidden">Optional</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="ff-locked px-3 py-2 border-top"><i class="fas fa-lock me-1"></i>Always shown and required: <?= Html::encode(implode(', ', $cfg['locked'])) ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php
$this->registerJs(<<<'JS'
(function () {
    function sync(tr) {
        var show = tr.querySelector('[data-ff-show]'), req = tr.querySelector('[data-ff-req]');
        tr.classList.toggle('is-hidden', !show.checked);
        if (req) { req.disabled = !show.checked; if (!show.checked) { req.checked = false; } }
    }
    document.querySelectorAll('[data-ff-form] tbody tr').forEach(function (tr) {
        tr.querySelector('[data-ff-show]').addEventListener('change', function () { sync(tr); });
    });
    document.querySelectorAll('[data-ff-all]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            a.closest('[data-ff-form]').querySelectorAll('tbody tr').forEach(function (tr) {
                tr.querySelector('[data-ff-show]').checked = true; sync(tr);
            });
        });
    });
    document.querySelectorAll('[data-ff-reset]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            a.closest('[data-ff-form]').querySelectorAll('tbody tr').forEach(function (tr) {
                var d = tr.dataset.default, req = tr.querySelector('[data-ff-req]');
                tr.querySelector('[data-ff-show]').checked = d !== 'hidden';
                sync(tr);
                if (req) { req.checked = d === 'required'; }
            });
        });
    });
})();
JS);
