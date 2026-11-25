<?php
/**
 * Active / Ex-Employees tabs + the shared search bar for both employee lists.
 *
 * @var \yii\web\View $this
 * @var string $current     'active' | 'ex'
 * @var array  $tabCounts   ['active' => int, 'ex' => int]
 */

use backend\models\Developer;
use common\components\UserAccess;
use kartik\select2\Select2;
use yii\bootstrap5\Html;

$req       = Yii::$app->request;
$route     = $current === 'ex' ? 'ex-employees' : 'index';
$dept      = $req->get('department');
$hasFilter = trim((string)$req->get('q', '')) !== '' || ($dept !== null && $dept !== '')
    || $req->get('name') || $req->get('designation') || $req->get('email') || $req->get('mobile');
$keep      = array_filter(['q' => $req->get('q'), 'department' => $dept], static fn($v) => $v !== null && $v !== '');
?>
<style>
.emp-tabs{display:flex;gap:.35rem;margin-bottom:.85rem;flex-wrap:wrap}
.emp-tabs a{display:inline-flex;align-items:center;gap:.45rem;padding:.4rem .85rem;border-radius:999px;border:1px solid var(--app-border);background:#fff;color:var(--app-text);font-size:.83rem;font-weight:500;text-decoration:none}
.emp-tabs a:hover{border-color:var(--app-accent);color:var(--app-accent)}
.emp-tabs a.active{background:var(--app-accent);border-color:var(--app-accent);color:#fff}
.emp-tabs .n{min-width:1.4rem;padding:0 .4rem;border-radius:999px;background:var(--app-border-soft);color:var(--app-text-muted);font-size:.72rem;font-weight:600;text-align:center}
.emp-tabs a.active .n{background:rgba(255,255,255,.25);color:#fff}
.emp-search{position:relative}
.emp-search i{position:absolute;left:.7rem;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:.8rem;pointer-events:none}
.emp-search input{padding-left:2rem}
</style>

<nav class="emp-tabs" aria-label="Employee lists">
    <?= Html::a('<i class="fas fa-user-check"></i> Active <span class="n">' . (int)$tabCounts['active'] . '</span>', ['index'] + $keep,
        ['class' => $current === 'active' ? 'active' : '', 'encode' => false, 'aria-current' => $current === 'active' ? 'page' : null]) ?>
    <?php if (UserAccess::checkAccess('developer/ex-employees')): ?>
    <?= Html::a('<i class="fas fa-user-clock"></i> Ex-Employees <span class="n">' . (int)$tabCounts['ex'] . '</span>', ['ex-employees'] + $keep,
        ['class' => $current === 'ex' ? 'active' : '', 'encode' => false, 'aria-current' => $current === 'ex' ? 'page' : null]) ?>
    <?php endif; ?>
</nav>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2 px-3">
        <form method="get" action="<?= \yii\helpers\Url::to([$route]) ?>" class="row g-2 align-items-center">
            <div class="col-md-5 emp-search">
                <i class="fas fa-magnifying-glass"></i>
                <input type="search" name="q" value="<?= Html::encode($req->get('q')) ?>" class="form-control form-control-sm"
                       placeholder="Search name, emp code, email, phone or designation…" aria-label="Search employees">
            </div>
            <div class="col-md-3">
                <?= Select2::widget([
                    'name'          => 'department',
                    'value'         => $dept,
                    'data'          => Developer::$departments,
                    'size'          => Select2::SMALL,
                    'options'       => ['placeholder' => 'All departments', 'id' => 'emp-filter-dept'],
                    'pluginOptions' => ['allowClear' => true, 'width' => '100%', 'minimumResultsForSearch' => -1],
                ]) ?>
            </div>
            <div class="col-auto">
                <button class="btn btn-secondary btn-sm"><i class="fas fa-filter me-1"></i>Apply</button>
                <?php if ($hasFilter): ?>
                    <?= Html::a('Clear', [$route], ['class' => 'btn btn-outline-secondary btn-sm']) ?>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
