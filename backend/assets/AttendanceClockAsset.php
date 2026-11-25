<?php

namespace backend\assets;

use yii\web\AssetBundle;

/**
 * Header attendance clock (views/_ui/_attendance_clock.php): check in, break /
 * resume, check out, live timers and today's timeline.
 */
class AttendanceClockAsset extends AssetBundle
{
    public $basePath = '@webroot';
    public $baseUrl = '@web';
    public $css = [
        'css/attendance-clock.css',
    ];
    public $js = [
        'js/attendance-clock.js',
    ];
    public $depends = [
        AppAsset::class,
    ];
}
