<?php
/**
 * List / Stage view switch for the open lead lists. The choice is remembered
 * (LeadController::leadView()); stage view is the default.
 *
 * @var string $active 'list' | 'board'
 * @var string $list   index | my-leads | assigned
 */

use yii\bootstrap5\Html;

$items = [
    'list'  => [[$list, 'view' => 'list'], 'fa-list', 'List view'],
    'board' => [['board', 'list' => $list], 'fa-columns', 'Stage view'],
];
?>
<div class="btn-group btn-group-sm lb-toggle" role="group" aria-label="Lead view">
    <?php foreach ($items as $key => [$route, $icon, $label]): ?>
        <?= Html::a('<i class="fas ' . $icon . '"></i><span class="visually-hidden">' . $label . '</span>', $route, [
            'class'        => 'btn btn-outline-secondary' . ($key === $active ? ' active' : ''),
            'title'        => $label,
            'aria-current' => $key === $active ? 'page' : null,
            'encode'       => false,
        ]) ?>
    <?php endforeach; ?>
</div>
