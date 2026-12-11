<?php
/**
 * Products page of the quotation PDF (mPDF), placed right after the cover:
 * the name and images of every catalogue product picked on the quotation.
 *
 * @var backend\models\Product[] $products  distinct products, in line-item order
 */

use yii\helpers\Html;

// Box each image is fitted into (mm). Three images per row on an A4 page with 12 mm margins.
$boxW = 56;
$boxH = 46;

/** <img> sized to fit the box, keeping its proportions; '' when the file cannot be used. */
$imgTag = function (backend\models\ProductImage $img, float $boxW, float $boxH): string {
    $path = $img->getFilePath();
    if ($path === null) {
        return '';
    }
    // mPDF needs GD for PNG transparency and for WebP.
    if (!extension_loaded('gd') && preg_match('/\.(png|webp)$/i', $path)) {
        return '';
    }
    $size = @getimagesize($path);
    if (!$size || $size[0] <= 0 || $size[1] <= 0) {
        return '';
    }
    $scale = min($boxW / $size[0], $boxH / $size[1]);
    $w = round($size[0] * $scale, 1);
    $h = round($size[1] * $scale, 1);
    return '<img src="' . Html::encode($path) . '" style="width:' . $w . 'mm; height:' . $h . 'mm;">';
};
?>
<style>
    td, div, span { font-family: dejavusans; color: #1f2a37; }
    div.ptitle { font-size: 14pt; text-align: center; background: #eef4ef; border: 0.3mm solid #cdd8cf; padding: 3mm; margin-bottom: 5mm; }
    table.prod { width: 100%; border-collapse: collapse; margin-bottom: 5mm; page-break-inside: avoid; }
    td.head { background: #eef4ef; border-left: 1.2mm solid #2f7a4a; padding: 2mm 3mm; font-size: 9pt; }
    span.name { font-size: 11pt; font-weight: bold; color: #1f2a37; }
    span.muted { color: #6b7280; font-size: 8.2pt; }
    td.img { width: 33.3%; height: 50mm; text-align: center; vertical-align: middle; border: 0.3mm solid #cdd8cf; padding: 2mm; }
    td.noimg { color: #94a3b8; font-size: 8.5pt; padding: 3mm; border: 0.3mm solid #cdd8cf; }
</style>
<div>
    <div class="ptitle">Product Images</div>
    <?php foreach ($products as $n => $p):
        $tags = array_values(array_filter(array_map(fn($img) => $imgTag($img, $boxW, $boxH), $p->images)));
        $meta = array_filter([$p->product_code, $p->category->name ?? null]);
        ?>
        <table class="prod">
            <tr>
                <td class="head" colspan="3">
                    <span class="name"><?= sprintf('%02d', $n + 1) ?>. <?= Html::encode($p->item_name) ?></span>
                    <?php if ($meta): ?><br><span class="muted"><?= Html::encode(implode(' · ', $meta)) ?></span><?php endif; ?>
                    <?php if ($p->short_description): ?><br><span style="font-size:8.5pt;"><?= Html::encode($p->short_description) ?></span><?php endif; ?>
                </td>
            </tr>
            <?php if ($tags): ?>
                <?php foreach (array_chunk($tags, 3) as $row): ?>
                    <tr>
                        <?php for ($c = 0; $c < 3; $c++): ?>
                            <?php if (isset($row[$c])): ?>
                                <td class="img"><?= $row[$c] ?></td>
                            <?php else: ?>
                                <td style="width:33.3%; border:none;"></td>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td class="noimg" colspan="3">No image added for this product.</td></tr>
            <?php endif; ?>
        </table>
    <?php endforeach; ?>
</div>
