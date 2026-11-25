<?php
/**
 * Header attendance clock for the signed-in employee. Rendered by layouts/main.php
 * only when the login has an employee profile. web/js/attendance-clock.js draws the
 * buttons and timeline from the state below and keeps it in sync.
 *
 * @var yii\web\View $this
 * @var backend\models\Developer $developer
 */

use backend\assets\AttendanceClockAsset;
use backend\components\AttendanceClock;
use yii\bootstrap5\Html;
use yii\helpers\Json;
use yii\helpers\Url;

AttendanceClockAsset::register($this);
?>
<div class="ac dropdown" data-attendance-clock
     data-state="<?= Html::encode(Json::encode(AttendanceClock::state($developer))) ?>"
     data-url-state="<?= Html::encode(Url::to(['/attendance/clock'])) ?>"
     data-url-check-in="<?= Html::encode(Url::to(['/attendance/check-in'])) ?>"
     data-url-break-start="<?= Html::encode(Url::to(['/attendance/break-start'])) ?>"
     data-url-break-end="<?= Html::encode(Url::to(['/attendance/break-end'])) ?>"
     data-url-check-out="<?= Html::encode(Url::to(['/attendance/check-out'])) ?>"
     data-url-history="<?= Html::encode(Url::to(['/attendance/my-attendance'])) ?>">
    <button type="button" class="ac-chip" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Today's attendance">
        <span class="ac-dot"></span><span class="ac-chip-label">Attendance</span><span class="ac-timer"></span>
    </button>
    <div class="ac-actions"></div>
    <div class="dropdown-menu dropdown-menu-end ac-panel" aria-label="Today's attendance"></div>
</div>
