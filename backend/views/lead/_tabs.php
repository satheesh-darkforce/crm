<?php
/**
 * Lead list tabs, shared by the list and stage views. Open lists open in the
 * user's chosen view (LeadController::boardRedirect()).
 *
 * @var string $active  index | my-leads | assigned | converted | dropped
 */

use common\components\UserAccess;
use yii\bootstrap5\Html;

$tabs = [
    'index'     => 'Manage Leads',
    'my-leads'  => 'My Leads',
    'assigned'  => 'Assigned Leads',
    'projects'  => 'Projects',
    'converted' => 'Converted Leads',
    'dropped'   => 'Dropped Leads',
];
?>
<nav class="ui-tabs" aria-label="Lead lists">
    <?php foreach ($tabs as $route => $label): ?>
        <?php if (UserAccess::showInMenu('lead/' . $route)): ?>
            <?= Html::a($label, [$route], ['class' => $route === $active ? 'active' : '', 'aria-current' => $route === $active ? 'page' : null]) ?>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>
