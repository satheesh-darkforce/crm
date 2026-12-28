<?php

namespace backend\assets;

use yii\web\AssetBundle;

/**
 * Lead / project workspace on their view pages (css/record-view.css, js/record-view.js):
 * stage bar, notes timeline, click-to-edit fields, team cards, attachments.
 * The page passes its endpoints on the .rv-page wrapper (data-urls).
 */
class RecordViewAsset extends AssetBundle
{
    public $basePath = '@webroot';
    public $baseUrl = '@web';
    public $css = [
        'css/record-view.css',
    ];
    public $js = [
        'js/record-view.js',
    ];
    public $depends = [
        PageUiAsset::class,
    ];
}
