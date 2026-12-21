<?php
/**
 * Employee "My attendance" view of the Monthly Attendance page.
 *
 * Shown to everyone who can only see their own attendance (the admin grid is
 * kept for admins / sub-admins / users with the view-all permission).
 *
 * @var \yii\web\View $this
 * @var \backend\models\Developer|null $myDev
 * @var string[] $dates
 * @var string $fromDate
 * @var string $toDate
 * @var int $year
 * @var int $month
 * @var array $dailyMap
 * @var array $lopSummary
 * @var array $lockedMonths
 * @var array|null $lateExcuseSummary
 */

use yii\bootstrap5\Html;
use yii\helpers\Url;

$fmt = static function ($n): string {
    $n = (float) $n;
    return $n > 0 ? rtrim(rtrim(number_format($n, 1), '0'), '.') : '0';
};
$hm = static function (int $min): string {
    return $min > 0 ? sprintf('%dh %02dm', intdiv($min, 60), $min % 60) : '—';
};

// Status categories → label, colour, icon (colours match the admin grid legend).
$cats = [
    'present'    => ['Present',    '#047716', 'bi-check-circle'],
    'late'       => ['Late',       '#0055ff', 'bi-alarm'],
    'leave'      => ['Leave',      '#9400D3', 'bi-airplane'],
    'absent'     => ['Absent',     '#c3325f', 'bi-x-circle'],
    'halfday'    => ['Half day',   '#C46ED3', 'bi-circle-half'],
    'od'         => ['On duty',    '#ec971f', 'bi-briefcase'],
    'permission' => ['Permission', '#ff5500', 'bi-hourglass-split'],
    'holiday'    => ['Holiday',    '#5897fb', 'bi-calendar-heart'],
];

$devMap   = $myDev ? ($dailyMap[$myDev->id] ?? []) : [];
$lop      = $myDev ? ($lopSummary[$myDev->id] ?? []) : [];
$today    = date('Y-m-d');
$locked   = !empty($lockedMonths[sprintf('%04d-%02d', $year, $month)]);

// Company holidays in the month (shown even before a daily record exists).
$holidays = [];
foreach (\backend\models\Holiday::find()->where(['status' => 1])
    ->andWhere(['between', 'date', $fromDate, $toDate])->all() as $h) {
    $holidays[date('Y-m-d', strtotime($h->date))] = (string) $h->reason;
}

// ── Build one row per day ────────────────────────────────────────────────
$days = [];
$count = array_fill_keys(array_keys($cats), 0);
$count['remarks'] = 0;
$count['norecord'] = 0;
$totalLeave = $totalAbs = $clApplied = 0.0;
$totalLate = 0;
$workedMin = 0;
$workedDays = 0;

foreach ($dates as $date) {
    $da  = $devMap[$date] ?? null;
    $row = [
        'date' => $date, 'da' => $da, 'tags' => [], 'main' => null,
        'in' => null, 'out' => null, 'mLate' => false, 'eLate' => false,
        'mOW' => false, 'eOW' => false, 'min' => 0,
        'remarks' => $da && $da->remarks !== null && $da->remarks !== '',
        'holiday' => $holidays[$date] ?? null,
        'future' => $date > $today,
        'weekoff' => false,
    ];

    if ($da) {
        $lt = (int) $da->leave_type;
        $row['mOW']   = (int) $da->morning_office_work === 1;
        $row['eOW']   = (int) $da->evening_office_work === 1;
        $row['mLate'] = !$row['mOW'] && (int) $da->morning_late === 1;
        $row['eLate'] = !$row['eOW'] && (int) $da->evening_late === 1;
        $row['in']    = !empty($da->in_time) ? date('h:i A', strtotime($da->in_time)) : null;
        $row['out']   = !empty($da->out_time) ? date('h:i A', strtotime($da->out_time)) : null;

        if ($da->is_holiday) {
            $row['main'] = 'holiday';
        } else {
            $row['main'] = [1 => 'present', 2 => 'od', 3 => 'absent', 5 => 'late',
                6 => 'permission', 7 => 'leave', 8 => 'halfday'][$lt] ?? ((int) $da->is_present ? 'present' : null);
        }
        if ($row['main']) {
            $row['tags'][] = $row['main'];
        }
        if (($row['mLate'] || $row['eLate']) && !in_array('late', $row['tags'], true)) {
            $row['tags'][] = 'late';
        }
        if ((int) $da->is_permission === 1 && !in_array('permission', $row['tags'], true)) {
            $row['tags'][] = 'permission';
        }

        // Hours: stored worked minutes, else check-in → check-out less breaks.
        $min = (int) $da->worked_minutes;
        if ($min <= 0 && !empty($da->in_time) && !empty($da->out_time)) {
            $min = max(0, (int) ((strtotime($da->out_time) - strtotime($da->in_time)) / 60) - (int) $da->break_minutes);
        }
        $row['min'] = $min;
        if ($min > 0) {
            $workedMin += $min;
            $workedDays++;
        }

        // Totals — same rules as the admin grid.
        if (!$da->is_holiday) {
            $ml = (int) $da->morning_leave;
            $el = (int) $da->evening_leave;
            $isPresent = (int) $da->is_present;
            $tlop = (float) $da->total_lop;
            $clDeb = (float) $da->cl_debited;
            if ($lt === 7 && $isPresent === 0)              { $totalLeave += 1; }
            if ($lt === 8 && $ml === 1 && $isPresent === 1) { $totalLeave += 0.5; }
            if ($lt === 8 && $el === 1 && $isPresent === 1) { $totalLeave += 0.5; }
            if ($lt === 7 && $tlop == 1 && $isPresent === 0 && $clDeb == 0) { $totalAbs += 1; }
            if ($lt === 8 && $ml === 1 && $isPresent === 1) { $totalAbs += 0.5; }
            if ($lt === 8 && $el === 1 && $isPresent === 1) { $totalAbs += 0.5; }
            if ($lt === 3) { $totalAbs += 1; }
            $totalLate += ($row['mLate'] ? 1 : 0) + ($row['eLate'] ? 1 : 0);
            if ($clDeb > 0) {
                if ($lt === 7 && $clDeb == 1 && $isPresent === 0) { $clApplied += 1; }
                if ($lt === 8 && $ml === 1 && $isPresent === 1 && $clDeb == 0.5) { $clApplied += 0.5; }
                if ($lt === 8 && $el === 1 && $isPresent === 1 && $clDeb == 0.5) { $clApplied += 0.5; }
            }
        }
    } elseif ($row['holiday']) {
        $row['main'] = 'holiday';
        $row['tags'][] = 'holiday';
    } elseif (date('N', strtotime($date)) == 7) {
        $row['weekoff'] = true;   // Sunday with no record = weekly off
    } elseif (!$row['future']) {
        $row['tags'][] = 'norecord';
    }

    if ($row['remarks']) {
        $row['tags'][] = 'remarks';
    }
    foreach (array_unique($row['tags']) as $t) {
        $count[$t] = ($count[$t] ?? 0) + 1;
    }
    $days[] = $row;
}

$lateLop     = (float) ($lop['lateLop'] ?? 0);
$hoursLop    = (float) ($lop['hoursLop'] ?? 0);
$sandwichLop = (float) ($lop['sandwichLop'] ?? 0);
$totalLop    = $totalAbs + $lateLop + $hoursLop + $sandwichLop;
// Count each day once ("late" / "permission" tags can sit on a present day).
$presentDays = 0.0;
foreach ($days as $r) {
    if (in_array($r['main'], ['present', 'late', 'od', 'permission'], true)) { $presentDays += 1; }
    elseif ($r['main'] === 'halfday') { $presentDays += 0.5; }
}

// Month navigation.
$monthStart = strtotime($fromDate);
$prevTs = strtotime('-1 month', $monthStart);
$nextTs = strtotime('+1 month', $monthStart);
$canPrev = (int) date('Y', $prevTs) >= 2010;
$canNext = date('Y-m', $nextTs) <= date('Y-m');
$navUrl = static fn(int $ts) => Url::to(['monthly-attendance', 'year' => (int) date('Y', $ts), 'month' => (int) date('n', $ts)]);
$isThisMonth = date('Y-m', $monthStart) === date('Y-m');

$badge = static function (string $cat) use ($cats): string {
    [$label, $color, $icon] = $cats[$cat];
    return '<span class="ma-pill" style="--c:' . $color . '"><i class="bi ' . $icon . '"></i> ' . $label . '</span>';
};
?>
<style>
.my-att .ma-nav{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem}
.my-att .ma-nav .form-select{width:auto;min-width:110px}
.my-att .ma-nav .btn-icon{width:34px;height:31px;display:inline-flex;align-items:center;justify-content:center;padding:0}
.my-att .ma-tile{border:0;border-radius:12px;box-shadow:0 1px 3px rgba(15,23,42,.08);height:100%}
.my-att .ma-tile .card-body{padding:.8rem 1rem}
.my-att .ma-tile .t-label{font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;color:#64748b;font-weight:600}
.my-att .ma-tile .t-value{font-size:1.45rem;font-weight:700;line-height:1.15;color:#0f172a;white-space:nowrap}
.my-att .ma-tile .t-value.sm{font-size:1.15rem;line-height:1.45}
.my-att .ma-tile .t-sub{font-size:.72rem;color:#64748b;margin-top:2px}
.my-att .ma-tile .t-ico{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:1rem;color:var(--c);background:color-mix(in srgb,var(--c) 12%,#fff)}
.my-att .ma-pill{display:inline-flex;align-items:center;gap:3px;font-size:.68rem;font-weight:600;padding:1px 7px;border-radius:999px;color:var(--c);background:color-mix(in srgb,var(--c) 12%,#fff);border:1px solid color-mix(in srgb,var(--c) 30%,#fff);white-space:nowrap}
.my-att .ma-chips{display:flex;flex-wrap:wrap;gap:.4rem}
.my-att .ma-chip{border:1px solid #dbe2ea;background:#fff;border-radius:999px;font-size:.76rem;padding:3px 11px;color:#334155;cursor:pointer;display:inline-flex;align-items:center;gap:5px}
.my-att .ma-chip .dot{width:8px;height:8px;border-radius:50%;background:var(--c,#94a3b8)}
.my-att .ma-chip .n{font-weight:700;color:#0f172a}
.my-att .ma-chip.active{background:#0f172a;border-color:#0f172a;color:#fff}
.my-att .ma-chip.active .n{color:#fff}
.my-att .ma-chip:disabled{opacity:.45;cursor:default}
.my-att .ma-cal{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:6px}
.my-att .ma-cal .dow{font-size:.7rem;font-weight:700;text-transform:uppercase;color:#64748b;text-align:center;padding:2px 0}
.my-att .ma-day{border:1px solid #e2e8f0;border-radius:10px;background:#fff;min-height:104px;padding:6px 7px;display:flex;flex-direction:column;gap:3px;position:relative;font-size:.72rem;transition:box-shadow .15s,opacity .15s}
.my-att .ma-day.blank{border:0;background:transparent}
.my-att .ma-day .dn{font-weight:700;font-size:.85rem;color:#0f172a;display:flex;justify-content:space-between;align-items:center}
.my-att .ma-day .dn small{font-weight:500;color:#94a3b8;font-size:.65rem}
.my-att .ma-day.today{border-color:#2563eb;box-shadow:0 0 0 2px rgba(37,99,235,.15)}
.my-att .ma-day.future{background:#f8fafc;color:#94a3b8}
.my-att .ma-day.sun{background:#fbfcfe}
.my-att .ma-day.clickable{cursor:pointer}
.my-att .ma-day.clickable:hover{box-shadow:0 2px 8px rgba(15,23,42,.12)}
.my-att .ma-day .tm{color:#334155;white-space:nowrap}
.my-att .ma-day .tm.late,.my-att .ma-list .late{color:#c0392b;font-weight:600}
.my-att .ma-day .hrs{color:#64748b}
.my-att .ma-day .rm{position:absolute;right:6px;bottom:5px;color:#0891b2}
.my-att .ma-day .hol{color:#2563eb;font-size:.66rem;line-height:1.2}
.my-att .ma-dim{opacity:.22}
.my-att .ma-list th{font-size:.72rem;text-transform:uppercase;color:#64748b;white-space:nowrap}
.my-att .ma-list td{font-size:.8rem;vertical-align:middle}
.my-att .ma-list tr.today td{background:#eff6ff}
.my-att .ma-empty{padding:2.5rem 1rem;text-align:center;color:#64748b}
@media (max-width:767.98px){
  .my-att .ma-nav .form-select{min-width:0}
  .my-att .ma-nav{flex-wrap:nowrap}
  .my-att .ma-cal{gap:3px}
  .my-att .ma-day{min-height:62px;padding:4px;font-size:.62rem}
  .my-att .ma-day .tm,.my-att .ma-day .hrs,.my-att .ma-day .hol{display:none}
  .my-att .ma-day .ma-pill{padding:0 4px;font-size:.58rem}
  .my-att .ma-day .ma-pill i{display:none}
}
</style>

<div class="my-att">
    <div class="ui-head">
        <div>
            <h1>Monthly Attendance</h1>
            <div class="ui-sub">
                <?= Html::encode(date('F Y', $monthStart)) ?>
                <?php if ($myDev): ?>
                    &middot; <?= Html::encode($myDev->developer_name) ?><?= $myDev->emp_code ? ' (' . Html::encode($myDev->emp_code) . ')' : '' ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="ui-actions">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#leavePolicyModal">
                <i class="bi bi-info-circle"></i> Leave policy
            </button>
            <?php if ($myDev): ?>
            <?= Html::a('<i class="bi bi-file-earmark-excel"></i> Export', ['monthly-attendance-export', 'year' => $year, 'month' => $month], ['class' => 'btn btn-success btn-sm', 'title' => 'Download this month\'s summary']) ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$myDev): ?>
        <div class="card border-0 shadow-sm"><div class="ma-empty">
            <i class="bi bi-person-x fs-2 d-block mb-2"></i>
            Your login is not linked to an employee profile, so there is no attendance to show.<br>
            Please contact your administrator.
        </div></div>
    <?php else: ?>

    <!-- Month navigation + view toggle -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <form method="get" id="my-att-form" class="ma-nav" action="<?= Url::to(['monthly-attendance']) ?>">
                <?php if ($canPrev): ?>
                    <a href="<?= $navUrl($prevTs) ?>" class="btn btn-outline-secondary btn-sm btn-icon" title="Previous month"><i class="bi bi-chevron-left"></i></a>
                <?php else: ?>
                    <span class="btn btn-outline-secondary btn-sm btn-icon disabled"><i class="bi bi-chevron-left"></i></span>
                <?php endif; ?>
                <select name="month" class="form-select form-select-sm" aria-label="Month">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m ?>"<?= $m === $month ? ' selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                    <?php endfor; ?>
                </select>
                <select name="year" class="form-select form-select-sm" aria-label="Year">
                    <?php for ($y = (int) date('Y'); $y >= 2010; $y--): ?>
                        <option value="<?= $y ?>"<?= $y === $year ? ' selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
                <?php if ($canNext): ?>
                    <a href="<?= $navUrl($nextTs) ?>" class="btn btn-outline-secondary btn-sm btn-icon" title="Next month"><i class="bi bi-chevron-right"></i></a>
                <?php else: ?>
                    <span class="btn btn-outline-secondary btn-sm btn-icon disabled"><i class="bi bi-chevron-right"></i></span>
                <?php endif; ?>
                <?php if (!$isThisMonth): ?>
                    <?= Html::a('This month', ['monthly-attendance'], ['class' => 'btn btn-link btn-sm']) ?>
                <?php endif; ?>
            </form>
            <div class="btn-group btn-group-sm" role="group" aria-label="View">
                <button type="button" class="btn btn-outline-primary active" data-view="cal"><i class="bi bi-calendar3"></i> Calendar</button>
                <button type="button" class="btn btn-outline-primary" data-view="list"><i class="bi bi-list-ul"></i> List</button>
            </div>
        </div>
    </div>

    <?php if ($locked): ?>
        <div class="alert alert-secondary py-2 small"><i class="bi bi-lock"></i> The payslip for <?= Html::encode(date('F Y', $monthStart)) ?> has been generated — this month is locked and remarks can no longer be added.</div>
    <?php endif; ?>

    <!-- Summary tiles -->
    <div class="row g-2 mb-3">
        <?php
        $tiles = [
            ['Present days', $fmt($presentDays), $workedDays ? 'Avg ' . $hm((int) round($workedMin / $workedDays)) . ' / day' : 'No hours logged yet', 'bi-check-circle', '#047716'],
            ['Leave', $fmt($totalLeave), 'CL used ' . $fmt($clApplied) . ' · CL balance ' . $fmt($myDev->cl_backup), 'bi-airplane', '#9400D3'],
            ['Absent', $fmt($totalAbs), $count['norecord'] ? $count['norecord'] . ' day(s) with no record' : 'All days recorded', 'bi-x-circle', '#c3325f'],
            ['Late', (string) $totalLate, 'Late LOP ' . $fmt($lateLop) . ' day(s)', 'bi-alarm', '#0055ff'],
            ['Total LOP', $fmt($totalLop), 'Leave/abs ' . $fmt($totalAbs) . ' · Late ' . $fmt($lateLop) . ($hoursLop > 0 ? ' · Short hrs ' . $fmt($hoursLop) : '') . ($sandwichLop > 0 ? ' · Sandwich ' . $fmt($sandwichLop) : ''), 'bi-cash-coin', $totalLop > 0 ? '#c3325f' : '#64748b'],
            ['Hours worked', $hm($workedMin), $workedDays . ' day(s) with hours', 'bi-clock-history', '#0f766e'],
        ];
        foreach ($tiles as [$label, $value, $sub, $icon, $color]): ?>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card ma-tile"><div class="card-body d-flex gap-2 align-items-start">
                <div class="t-ico" style="--c:<?= $color ?>"><i class="bi <?= $icon ?>"></i></div>
                <div class="min-w-0">
                    <div class="t-label"><?= $label ?></div>
                    <div class="t-value<?= mb_strlen($value) > 5 ? ' sm' : '' ?>"<?= $label === 'Total LOP' && $totalLop > 0 ? ' style="color:#c3325f"' : '' ?>><?= Html::encode($value) ?></div>
                    <div class="t-sub"><?= Html::encode($sub) ?></div>
                </div>
            </div></div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Status filter -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3">
            <div class="ma-chips" id="ma-chips">
                <button type="button" class="ma-chip active" data-f="all">All days <span class="n"><?= count($dates) ?></span></button>
                <?php foreach ($cats as $key => [$label, $color]): ?>
                    <button type="button" class="ma-chip" data-f="<?= $key ?>" style="--c:<?= $color ?>"<?= $count[$key] ? '' : ' disabled' ?>><span class="dot"></span><?= $label ?> <span class="n"><?= $count[$key] ?></span></button>
                <?php endforeach; ?>
                <button type="button" class="ma-chip" data-f="norecord"<?= $count['norecord'] ? '' : ' disabled' ?>><span class="dot"></span>No record <span class="n"><?= $count['norecord'] ?></span></button>
                <button type="button" class="ma-chip" data-f="remarks" style="--c:#0891b2"<?= $count['remarks'] ? '' : ' disabled' ?>><i class="bi bi-chat-left-text"></i> With remarks <span class="n"><?= $count['remarks'] ?></span></button>
            </div>
        </div>
    </div>

    <!-- Calendar view -->
    <div class="card border-0 shadow-sm mb-3" id="ma-cal-view">
        <div class="card-body p-2 p-md-3">
            <div class="ma-cal">
                <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dw): ?>
                    <div class="dow"><?= $dw ?></div>
                <?php endforeach; ?>
                <?php for ($b = 1, $lead = (int) date('N', $monthStart); $b < $lead; $b++): ?>
                    <div class="ma-day blank"></div>
                <?php endfor; ?>
                <?php foreach ($days as $r):
                    $da = $r['da'];
                    $clickable = $da && !$locked;
                    $cls = 'ma-day' . ($r['date'] === $today ? ' today' : '') . ($r['future'] ? ' future' : '')
                        . (date('N', strtotime($r['date'])) == 7 ? ' sun' : '') . ($clickable ? ' clickable remarks-btn' : '');
                ?>
                <div class="<?= $cls ?>" data-tags="<?= implode(' ', $r['tags']) ?>"<?= $clickable ? ' data-id="' . (int) $da->id . '" title="Click to add / view remarks"' : '' ?>>
                    <div class="dn"><?= (int) date('j', strtotime($r['date'])) ?> <small><?= date('D', strtotime($r['date'])) ?></small></div>
                    <?php if ($r['main']): ?>
                        <div><?= $badge($r['main']) ?><?php if ($r['main'] !== 'late' && in_array('late', $r['tags'], true)): ?> <?= $badge('late') ?><?php endif; ?></div>
                    <?php elseif (in_array('norecord', $r['tags'], true)): ?>
                        <div><span class="ma-pill" style="--c:#94a3b8">No record</span></div>
                    <?php elseif ($r['weekoff']): ?>
                        <div><span class="ma-pill" style="--c:#64748b">Week off</span></div>
                    <?php endif; ?>
                    <?php if ($r['holiday']): ?><div class="hol"><?= Html::encode($r['holiday']) ?></div><?php endif; ?>
                    <?php if ($r['in'] || $r['out']): ?>
                        <div class="tm<?= $r['mLate'] ? ' late' : '' ?>"><i class="bi bi-box-arrow-in-right"></i> <?= $r['in'] ?: '—' ?><?= $r['mOW'] ? ' <small class="text-primary">(OW)</small>' : '' ?></div>
                        <div class="tm<?= $r['eLate'] ? ' late' : '' ?>"><i class="bi bi-box-arrow-right"></i> <?= $r['out'] ?: '—' ?><?= $r['eOW'] ? ' <small class="text-primary">(OW)</small>' : '' ?></div>
                    <?php endif; ?>
                    <?php if ($r['min'] > 0): ?><div class="hrs"><i class="bi bi-clock"></i> <?= $hm($r['min']) ?></div><?php endif; ?>
                    <?php if ($r['remarks']): ?><i class="bi bi-chat-left-text-fill rm" title="Has remarks"></i><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- List view -->
    <div class="card border-0 shadow-sm mb-3 d-none" id="ma-list-view">
        <div class="table-responsive">
            <table class="table table-hover mb-0 ma-list">
                <thead>
                    <tr><th>Date</th><th>Status</th><th>Check-in</th><th>Check-out</th><th>Hours</th><th>Remarks</th></tr>
                </thead>
                <tbody>
                <?php foreach ($days as $r): $da = $r['da']; ?>
                    <tr class="<?= $r['date'] === $today ? 'today' : '' ?>" data-tags="<?= implode(' ', $r['tags']) ?>">
                        <td class="text-nowrap"><strong><?= date('d M', strtotime($r['date'])) ?></strong> <span class="text-muted small"><?= date('D', strtotime($r['date'])) ?></span></td>
                        <td>
                            <?php if ($r['main']): ?>
                                <?= $badge($r['main']) ?>
                                <?php foreach ($r['tags'] as $t): if ($t !== $r['main'] && isset($cats[$t])): ?> <?= $badge($t) ?><?php endif; endforeach; ?>
                                <?php if ($r['holiday']): ?><span class="text-muted small ms-1"><?= Html::encode($r['holiday']) ?></span><?php endif; ?>
                            <?php elseif ($r['weekoff']): ?>
                                <span class="ma-pill" style="--c:#64748b">Week off</span>
                            <?php elseif ($r['future']): ?>
                                <span class="text-muted small">Upcoming</span>
                            <?php else: ?>
                                <span class="ma-pill" style="--c:#94a3b8">No record</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap<?= $r['mLate'] ? ' late' : '' ?>"><?= $r['in'] ?: '—' ?><?= $r['mOW'] ? ' <small class="text-primary">(Office work)</small>' : '' ?><?= $r['mLate'] ? ' <small>(late)</small>' : '' ?></td>
                        <td class="text-nowrap<?= $r['eLate'] ? ' late' : '' ?>"><?= $r['out'] ?: '—' ?><?= $r['eOW'] ? ' <small class="text-primary">(Office work)</small>' : '' ?><?= $r['eLate'] ? ' <small>(early)</small>' : '' ?></td>
                        <td class="text-nowrap"><?= $hm($r['min']) ?></td>
                        <td>
                            <?php if ($da && !$locked): ?>
                                <button type="button" class="btn btn-sm <?= $r['remarks'] ? 'btn-outline-info' : 'btn-outline-secondary' ?> py-0 remarks-btn" data-id="<?= (int) $da->id ?>">
                                    <i class="bi bi-chat-left-text"></i> <?= $r['remarks'] ? 'View' : 'Add' ?>
                                </button>
                            <?php elseif ($r['remarks']): ?>
                                <span class="text-muted small" title="<?= Html::encode($da->remarks) ?>"><i class="bi bi-chat-left-text"></i> <?= Html::encode(mb_strimwidth((string) $da->remarks, 0, 40, '…')) ?></span>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="text-muted small mb-3" id="ma-filter-empty" style="display:none">No days match this filter.</div>
    <?php endif; ?>
</div>
<?php
$this->registerJs(<<<'JS'
(function () {
    var root = document.querySelector('.my-att');
    if (!root) { return; }
    // Month / year selects jump straight to that month.
    var form = document.getElementById('my-att-form');
    if (form) {
        form.querySelectorAll('select').forEach(function (s) { s.addEventListener('change', function () { form.submit(); }); });
    }
    // Calendar / list toggle (remembered).
    var cal = document.getElementById('ma-cal-view'), list = document.getElementById('ma-list-view');
    var btns = root.querySelectorAll('[data-view]');
    function setView(v) {
        if (!cal || !list) { return; }
        cal.classList.toggle('d-none', v !== 'cal');
        list.classList.toggle('d-none', v !== 'list');
        btns.forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-view') === v); });
        try { localStorage.setItem('myAttView', v); } catch (e) {}
    }
    btns.forEach(function (b) { b.addEventListener('click', function () { setView(b.getAttribute('data-view')); }); });
    var saved = null;
    try { saved = localStorage.getItem('myAttView'); } catch (e) {}
    setView(saved === 'list' || (!saved && window.innerWidth < 576) ? 'list' : 'cal');
    // Status chips: dim non-matching calendar days, hide non-matching list rows.
    var chips = root.querySelectorAll('.ma-chip');
    var empty = document.getElementById('ma-filter-empty');
    chips.forEach(function (c) {
        c.addEventListener('click', function () {
            var f = c.getAttribute('data-f');
            chips.forEach(function (x) { x.classList.toggle('active', x === c); });
            var shown = 0;
            root.querySelectorAll('[data-tags]').forEach(function (el) {
                var ok = f === 'all' || (' ' + el.getAttribute('data-tags') + ' ').indexOf(' ' + f + ' ') !== -1;
                if (el.tagName === 'TR') { el.style.display = ok ? '' : 'none'; if (ok) { shown++; } }
                else { el.classList.toggle('ma-dim', !ok); }
            });
            if (empty) { empty.style.display = shown ? 'none' : ''; }
        });
    });
})();
JS, \yii\web\View::POS_READY);
