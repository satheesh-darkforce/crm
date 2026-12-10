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
    .qp { font-family: sans-serif; font-size: 9.5pt; color: #1e293b; }
    .qp h2 { font-size: 13pt; margin: 0 0 3mm; color: #0f7a2e; }
    .qp table.prod { width: 100%; border-collapse: collapse; margin-bottom: 5mm; page-break-inside: avoid; }
    .qp table.prod td.head { background: #f1f7f3; border-left: 1.2mm solid #0f7a2e; padding: 2mm 3mm; }
    .qp .name { font-size: 11.5pt; font-weight: bold; color: #0f3d24; }
    .qp .muted { color: #64748b; font-size: 8.5pt; }
    .qp td.img { width: 33.3%; height: 50mm; text-align: center; vertical-align: middle; border: 0.2mm solid #e2e8f0; padding: 2mm; }
    .qp td.noimg { color: #94a3b8; font-size: 8.5pt; padding: 3mm; border: 0.2mm solid #e2e8f0; }
</style>
<div class="qp">
    <h2>Products</h2>
    <?php foreach ($products as $p):
        $tags = array_values(array_filter(array_map(fn($img) => $imgTag($img, $boxW, $boxH), $p->images)));
        $meta = array_filter([$p->product_code, $p->category->name ?? null]);
        ?>
        <table class="prod">
            <tr>
                <td class="head" colspan="3">
                    <span class="name"><?= Html::encode($p->item_name) ?></span>
                    <?php if ($meta): ?><br><span class="muted"><?= Html::encode(implode(' · ', $meta)) ?></span><?php endif; ?>
                    <?php if ($p->short_description): ?><br><?= Html::encode($p->short_description) ?><?php endif; ?>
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
