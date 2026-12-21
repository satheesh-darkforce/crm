<?php
/** @var yii\web\View $this */
/** @var backend\models\Product $model */
/** @var array<int,string> $categories */

use backend\models\Product;
use kartik\select2\Select2;
use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;

$features = $model->featureList ?: [''];
$specs    = $model->specList ?: [['name' => '', 'value' => '']];
?>
<?php $form = ActiveForm::begin([
    'id'      => 'product-form',
    'options' => ['class' => 'ui-form', 'enctype' => 'multipart/form-data'],
]); ?>

<?php if ($model->hasErrors()): ?>
    <div class="alert alert-danger py-2 small">Please fix the highlighted fields below.</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <section class="p-section">
            <h2>Basics</h2>
            <div class="row g-2">
                <div class="col-md-8">
                    <?= $form->field($model, 'item_name')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 255, 'placeholder' => 'e.g. Premium Balcony Artificial Grass Mat'])
                         ?>
                </div>
                <div class="col-md-4">
                    <?= $form->field($model, 'product_code')->textInput(['class' => 'form-control form-control-sm mono', 'maxlength' => 50])
                        ->hint('Unique. Suggested automatically.') ?>
                </div>
                <div class="col-md-5">
                    <?= $form->field($model, 'category_id')->widget(Select2::class, [
                        'data'          => $categories,
                        'size'          => Select2::SMALL,
                        'options'       => ['placeholder' => $categories ? 'Select category' : 'Add a category first'],
                        'pluginOptions' => ['allowClear' => true, 'width' => '100%'],
                    ])
                      ->hint($categories ? '' : Html::a('Add categories', ['categories'], ['target' => '_blank'])) ?>
                </div>
                <div class="col-md-3">
                    <?= $form->field($model, 'item_type')->dropDownList(Product::typeOptions(), ['class' => 'form-select form-select-sm'])
                         ?>
                </div>
                <div class="col-md-4">
                    <?= $form->field($model, 'hsn_code')->textInput(['class' => 'form-control form-control-sm mono', 'maxlength' => 8, 'inputmode' => 'numeric'])
                        ->label('HSN code') ?>
                </div>
                <div class="col-12">
                    <?= $form->field($model, 'short_description')->textInput(['class' => 'form-control form-control-sm', 'maxlength' => 255,
                        'placeholder' => 'One line shown in lists and on quotations']) ?>
                </div>
                <div class="col-12">
                    <?= $form->field($model, 'description')->textarea(['class' => 'form-control form-control-sm', 'rows' => 4, 'maxlength' => 10000]) ?>
                </div>
            </div>
        </section>

        <section class="p-section">
            <h2>Unit &amp; pricing</h2>
            <?php
            $per    = $model->units ? 'per ' . Html::encode($model->units) : 'per unit';
            $groups = [];
            foreach (Product::UNIT_GROUPS as $key => $g) {
                foreach (array_keys($g['units']) as $u) {
                    $groups[$u] = ['data-group' => $g['label'], 'data-decimals' => $g['decimals'] ? '1' : '0'];
                }
            }
            ?>
            <div class="row g-2">
                <div class="col-md-5">
                    <?= $form->field($model, 'units')->widget(Select2::class, [
                        'data'          => Product::unitDropdown(),
                        'size'          => Select2::SMALL,
                        'options'       => ['placeholder' => 'How is it sold?', 'options' => $groups],
                        'pluginOptions' => ['allowClear' => true, 'width' => '100%'],
                    ])->hint('<span id="unit-hint">Measured by area, length, weight, volume, count or as a service.</span>') ?>
                </div>
                <div class="col-md-4 col-7">
                    <?= $form->field($model, 'sale_price', ['inputTemplate' => '<div class="input-group input-group-sm"><span class="input-group-text">₹</span>{input}<span class="input-group-text p-per">' . $per . '</span></div>'])
                        ->textInput(['class' => 'form-control form-control-sm num', 'inputmode' => 'decimal', 'placeholder' => '0.00'])
                        ->label('Unit price')
                        ->hint('Optional. Price for one unit, before GST — fills in on quotations, proformas and invoices, where it can be changed.') ?>
                </div>
                <div class="col-md-3 col-5">
                    <?= $form->field($model, 'gst_rate')->widget(Select2::class, [
                        'data'          => Product::gstOptions(),
                        'size'          => Select2::SMALL,
                        'options'       => ['placeholder' => 'Select GST'],
                        'pluginOptions' => ['allowClear' => true, 'width' => '100%', 'minimumResultsForSearch' => -1],
                    ]) ?>
                </div>
                <div class="col-md-4 col-7">
                    <?= $form->field($model, 'mrp', ['inputTemplate' => '<div class="input-group input-group-sm"><span class="input-group-text">₹</span>{input}<span class="input-group-text p-per">' . $per . '</span></div>'])
                        ->textInput(['class' => 'form-control form-control-sm num', 'inputmode' => 'decimal', 'placeholder' => 'Optional'])
                        ->label('MRP / list price')->hint('Optional. Shows the discount.') ?>
                </div>
                <div class="col-md-8 d-flex align-items-center">
                    <?= $form->field($model, 'price_on_request', ['options' => ['class' => 'mb-0']])->checkbox(['class' => 'form-check-input'])
                        ->label('Price on request — quote the rate per site (custom work, packages)') ?>
                </div>
                <div class="col-12">
                    <div class="p-preview" id="price-preview" aria-live="polite"></div>
                </div>
            </div>
        </section>

        <section class="p-section" id="stock-section"<?= $model->isService() ? ' hidden' : '' ?>
                 data-orig-unit="<?= Html::encode($model->isNewRecord ? '' : (string)$model->getOldAttribute('units')) ?>"
                 data-stock="<?= $model->isNewRecord ? 0 : \backend\components\Stock::fmt($model->stock_qty) ?>"
                 data-unit-factors="<?= Html::encode(\yii\helpers\Json::encode(Product::UNIT_FACTORS)) ?>">
            <h2>Stock</h2>
            <div id="stock-unit-note" class="alert small py-2 d-none" aria-live="polite"></div>
            <?php $unitLbl = $model->units ? Html::encode($model->units) : 'units'; ?>
            <div class="row g-2">
                <?php if ($model->isNewRecord): ?>
                    <div class="col-md-6">
                        <?= $form->field($model, 'openingStock', ['inputTemplate' => '<div class="input-group input-group-sm">{input}<span class="input-group-text p-stock-unit">' . $unitLbl . '</span></div>'])
                            ->textInput(['class' => 'form-control form-control-sm num', 'inputmode' => 'decimal', 'placeholder' => '0'])
                            ->hint('Quantity you have now. Saved in the stock history as opening stock.') ?>
                    </div>
                <?php else: ?>
                    <div class="col-md-6">
                        <label class="form-label">Stock on hand</label>
                        <div class="form-control form-control-sm bg-light"><?= \backend\components\Stock::fmt($model->stock_qty) ?> <?= $unitLbl ?></div>
                        <div class="form-text">Change it with <b>Update stock</b> on the product page, so every change is kept in the history.</div>
                    </div>
                <?php endif; ?>
                <div class="col-md-6">
                    <?= $form->field($model, 'min_stock', ['inputTemplate' => '<div class="input-group input-group-sm">{input}<span class="input-group-text p-stock-unit">' . $unitLbl . '</span></div>'])
                        ->textInput(['class' => 'form-control form-control-sm num', 'inputmode' => 'decimal', 'placeholder' => 'Optional'])
                        ->hint('In the product\'s unit. When stock falls to this level you get a "please update stock" alert. Leave empty for no alert.' . (Product::unitAllowsDecimals($model->units) ? '' : ' Whole numbers only.')) ?>
                </div>
            </div>
        </section>
        <?php $this->registerJs("$('#product-item_type').on('change', function () { $('#stock-section').prop('hidden', this.value === '" . Product::TYPE_SERVICE . "'); });"); ?>

        <section class="p-section">
            <h2>Features</h2>
            <div data-repeat data-max="20">
                <div data-repeat-list>
                    <?php foreach ($features as $i => $f): ?>
                        <div class="p-repeat-row" data-repeat-row>
                            <input type="text" class="form-control form-control-sm" name="Product[featureList][<?= $i ?>]" value="<?= Html::encode($f) ?>" maxlength="150" placeholder="e.g. UV-stable, fade resistant">
                            <button type="button" class="btn btn-outline-secondary btn-sm p-repeat-remove" data-repeat-remove aria-label="Remove feature"><i class="fas fa-times"></i></button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <template data-repeat-template>
                    <div class="p-repeat-row" data-repeat-row>
                        <input type="text" class="form-control form-control-sm" name="Product[featureList][__i__]" maxlength="150" placeholder="Feature">
                        <button type="button" class="btn btn-outline-secondary btn-sm p-repeat-remove" data-repeat-remove aria-label="Remove feature"><i class="fas fa-times"></i></button>
                    </div>
                </template>
                <?php if ($model->hasErrors('featureList')): ?><div class="invalid-feedback d-block"><?= Html::encode($model->getFirstError('featureList')) ?></div><?php endif; ?>
                <button type="button" class="btn btn-outline-primary btn-sm mt-1" data-repeat-add><i class="fas fa-plus me-1"></i>Add feature</button>
            </div>
        </section>

        <section class="p-section">
            <h2>Specifications</h2>
            <div data-repeat data-max="30">
                <div data-repeat-list>
                    <?php foreach ($specs as $i => $s): ?>
                        <div class="p-repeat-row" data-repeat-row>
                            <input type="text" class="form-control form-control-sm p-spec-name" name="Product[specList][<?= $i ?>][name]" value="<?= Html::encode($s['name']) ?>" maxlength="60" placeholder="e.g. Pile height">
                            <input type="text" class="form-control form-control-sm" name="Product[specList][<?= $i ?>][value]" value="<?= Html::encode($s['value']) ?>" maxlength="200" placeholder="e.g. 40 mm">
                            <button type="button" class="btn btn-outline-secondary btn-sm p-repeat-remove" data-repeat-remove aria-label="Remove specification"><i class="fas fa-times"></i></button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <template data-repeat-template>
                    <div class="p-repeat-row" data-repeat-row>
                        <input type="text" class="form-control form-control-sm p-spec-name" name="Product[specList][__i__][name]" maxlength="60" placeholder="Name">
                        <input type="text" class="form-control form-control-sm" name="Product[specList][__i__][value]" maxlength="200" placeholder="Value">
                        <button type="button" class="btn btn-outline-secondary btn-sm p-repeat-remove" data-repeat-remove aria-label="Remove specification"><i class="fas fa-times"></i></button>
                    </div>
                </template>
                <?php if ($model->hasErrors('specList')): ?><div class="invalid-feedback d-block"><?= Html::encode($model->getFirstError('specList')) ?></div><?php endif; ?>
                <button type="button" class="btn btn-outline-primary btn-sm mt-1" data-repeat-add><i class="fas fa-plus me-1"></i>Add specification</button>
            </div>
        </section>
    </div>

    <div class="col-lg-4">
        <section class="p-section">
            <h2>Images</h2>
            <?php $images = $model->isNewRecord ? [] : $model->images; ?>
            <?php if ($images): ?>
                <div class="p-gallery mb-2">
                    <?php foreach ($images as $n => $img): ?>
                        <figure class="p-gallery-item<?= $n === 0 ? ' is-main' : '' ?>">
                            <img src="<?= Html::encode($img->url) ?>" alt="<?= Html::encode($model->item_name . ' — image ' . ($n + 1)) ?>" loading="lazy">
                            <figcaption>
                                <?php if ($n === 0): ?>
                                    <span class="p-gallery-badge">Main</span>
                                <?php else: ?>
                                    <?= Html::a('Set as main', ['main-image', 'id' => $model->id, 'image' => $img->id], ['class' => 'btn btn-link btn-sm p-0',
                                        'data' => ['method' => 'post']]) ?>
                                <?php endif; ?>
                                <?= Html::a('<i class="fas fa-trash"></i>', ['remove-image', 'id' => $model->id, 'image' => $img->id], ['class' => 'btn btn-link btn-sm text-danger p-0', 'encode' => false,
                                    'title' => 'Remove image', 'aria-label' => 'Remove image ' . ($n + 1),
                                    'data' => ['method' => 'post', 'confirm' => 'Remove this image?']]) ?>
                            </figcaption>
                        </figure>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (count($images) < Product::MAX_IMAGES): ?>
                <input type="file" name="image_files[]" id="product-image-file" accept=".jpg,.jpeg,.png,.webp" multiple
                       data-max-count="<?= Product::MAX_IMAGES - count($images) ?>"
                       data-max-total="<?= $this->context->uploadBudget() ?>"
                       class="form-control form-control-sm<?= $model->hasErrors('image') ? ' is-invalid' : '' ?>" aria-label="Product images">
                <div class="p-gallery mt-2" id="product-image-picked-list"></div>
                <div class="p-hint mt-1" id="product-image-picked" aria-live="polite"></div>
                <?php $this->registerJs(<<<'JS'
(function () {
    // Each pick ADDS to the chosen images (browsers normally replace them), so
    // images can be added one at a time or several at once. The input's file
    // list is rebuilt from `picked` so the normal form submit uploads them all.
    var input = document.getElementById('product-image-file');
    if (!input || typeof DataTransfer === 'undefined') return;
    var list = document.getElementById('product-image-picked-list');
    var note = document.getElementById('product-image-picked');
    var max = +input.dataset.maxCount, budget = +input.dataset.maxTotal, picked = [];
    var mb = function (b) { return (b / 1048576).toFixed(1) + ' MB'; };

    function sync() {
        var dt = new DataTransfer(), total = 0;
        picked.forEach(function (f) { dt.items.add(f); total += f.size; });
        input.files = dt.files;
        list.innerHTML = '';
        picked.forEach(function (f, i) {
            var fig = document.createElement('figure');
            fig.className = 'p-gallery-item';
            var img = document.createElement('img');
            img.alt = f.name;
            img.src = URL.createObjectURL(f);
            img.onload = function () { URL.revokeObjectURL(img.src); };
            var cap = document.createElement('figcaption');
            var name = document.createElement('span');
            name.className = 'text-truncate';
            name.title = f.name;
            name.textContent = f.name;
            var rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'btn btn-link btn-sm text-danger p-0';
            rm.setAttribute('aria-label', 'Remove ' + f.name);
            rm.innerHTML = '<i class="fas fa-times"></i>';
            rm.addEventListener('click', function () { picked.splice(i, 1); sync(); });
            cap.appendChild(name);
            cap.appendChild(rm);
            fig.appendChild(img);
            fig.appendChild(cap);
            list.appendChild(fig);
        });
        note.textContent = picked.length
            ? picked.length + ' new image' + (picked.length === 1 ? '' : 's') + ' (' + mb(total) + ') will be uploaded when you save.'
              + (picked.length < max ? ' Choose files again to add more.' : '')
            : '';
    }

    input.addEventListener('change', function () {
        var problems = [];
        Array.prototype.forEach.call(input.files, function (f) {
            var dup = picked.some(function (p) { return p.name === f.name && p.size === f.size && p.lastModified === f.lastModified; });
            if (dup) return;
            if (!/\.(jpe?g|png|webp)$/i.test(f.name)) { problems.push('"' + f.name + '" is not a JPG, PNG or WebP image.'); return; }
            if (f.size > 5 * 1024 * 1024) { problems.push('"' + f.name + '" is larger than 5 MB.'); return; }
            if (picked.length >= max) { problems.push('"' + f.name + '" was not added: this product can take ' + max + ' more image' + (max === 1 ? '' : 's') + '.'); return; }
            var total = picked.reduce(function (s, p) { return s + p.size; }, 0) + f.size;
            if (budget > 0 && total > budget) { problems.push('"' + f.name + '" was not added: one save can upload at most ' + Math.floor(budget / 1048576) + ' MB. Save, then add the rest.'); return; }
            picked.push(f);
        });
        sync();
        if (problems.length) alert(problems.join('\n'));
    });
})();
JS); ?>
            <?php endif; ?>
            <?php if ($model->hasErrors('image')): ?><div class="invalid-feedback d-block"><?= Html::encode($model->getFirstError('image')) ?></div><?php endif; ?>
            <div class="p-hint mt-1">
                Click <strong>Choose files</strong> as many times as you like — each pick is added to the list (or hold <kbd>Ctrl</kbd> to pick several at once).
                JPG, PNG or WebP, up to 5 MB each; at most <?= Product::MAX_IMAGES ?> per product.
                The main image is shown first in lists and quotations.
                <?php if ($model->hasErrors()): ?><br><strong>Choose the images again</strong> — browsers clear file fields when a form comes back with errors.<?php endif; ?>
            </div>
        </section>

        <section class="p-section">
            <h2>Availability</h2>
            <?= $form->field($model, 'is_active')->checkbox(['class' => 'form-check-input'])->label('Active — can be picked on new quotations and invoices') ?>
        </section>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
    <?= Html::submitButton($model->isNewRecord ? 'Save product' : 'Save changes', ['class' => 'btn btn-primary btn-sm px-4', 'name' => 'after', 'value' => 'view']) ?>
    <?php if ($model->isNewRecord): ?>
        <?= Html::submitButton('Save &amp; add another', ['class' => 'btn btn-outline-primary btn-sm', 'name' => 'after', 'value' => 'new', 'encode' => false]) ?>
    <?php endif; ?>
    <?= Html::a('Cancel', $model->isNewRecord ? ['index'] : ['view', 'id' => $model->id], ['class' => 'btn btn-outline-secondary btn-sm']) ?>
</div>

<?php ActiveForm::end(); ?>
<?php \backend\components\FormFields::register($this, 'product', $model, 'product-form'); /* Company Settings → Form fields */ ?>
