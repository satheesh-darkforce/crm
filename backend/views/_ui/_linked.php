<?php
/**
 * "Linked records" strip: the other steps of the sales chain for this record
 * (lead · client · quotations · invoices), each a chip that opens the record.
 *
 * @var array $items  [['icon' => 'bolt', 'label' => 'Lead', 'text' => 'Rohan Mehta', 'sub' => 'Converted', 'url' => …, 'tone' => 'accent'], …]
 * @var string|null $title
 */

use yii\bootstrap5\Html;

$items = array_values(array_filter($items ?? []));
if (!$items) {
    return;
}
?>
<div class="gd-linked" aria-label="Linked records">
    <span class="gd-linked-title"><i class="fas fa-link me-1"></i><?= Html::encode($title ?? 'Linked') ?></span>
    <?php foreach ($items as $it): ?>
        <?php $inner = '<span class="gd-linked-ic tone-' . Html::encode($it['tone'] ?? 'neutral') . '"><i class="fas fa-' . Html::encode($it['icon']) . '"></i></span>'
            . '<span class="gd-linked-body"><span class="gd-linked-lbl">' . Html::encode($it['label']) . '</span>'
            . '<span class="gd-linked-txt">' . Html::encode($it['text']) . (!empty($it['sub']) ? ' <small>· ' . Html::encode($it['sub']) . '</small>' : '') . '</span></span>'; ?>
        <?= !empty($it['url']) ? Html::a($inner, $it['url'], ['class' => 'gd-linked-chip']) : Html::tag('span', $inner, ['class' => 'gd-linked-chip is-static']) ?>
    <?php endforeach; ?>
</div>
