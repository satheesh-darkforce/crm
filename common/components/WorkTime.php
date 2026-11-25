<?php

namespace common\components;

use backend\models\Attendance;
use backend\models\AttendanceBreak;
use backend\models\LeaveSettings;

/**
 * Working time for one employee on one day — the single source for the header
 * clock (live, $now given) and the nightly AttendanceProcessor ($now null).
 *
 *   check-in  = earliest in_time of the day's attendance rows
 *   check-out = latest out_time
 *   breaks    = attendance_break rows started that day, clipped to [check-in, end]
 *   worked    = (end − check-in) − breaks, where end = check-out, or $now while live
 *
 * Without a check-out and without $now (nightly run of a day nobody closed),
 * worked is null — the day can't be measured and the hours rule is skipped.
 */
class WorkTime
{
    public const STATE_NONE    = 'none';     // not checked in
    public const STATE_WORKING = 'working';
    public const STATE_BREAK   = 'break';
    public const STATE_DONE    = 'done';     // checked out

    /**
     * @return array{state:string, attendance:?Attendance, in:?int, out:?int, breaks:array,
     *               openBreak:?AttendanceBreak, breakSecs:int, workedSecs:?int, spanSecs:?int}
     */
    public static function forDay(int $devId, string $date, ?int $now = null): array
    {
        $rows = Attendance::find()
            ->where(['developer_id' => $devId, 'status' => 1])
            ->andWhere('DATE(in_time) = :d', [':d' => $date])
            ->orderBy(['in_time' => SORT_ASC, 'id' => SORT_ASC])
            ->all();

        $result = [
            'state' => self::STATE_NONE, 'attendance' => $rows[0] ?? null, 'in' => null, 'out' => null,
            'breaks' => [], 'openBreak' => null, 'breakSecs' => 0, 'workedSecs' => null, 'spanSecs' => null,
        ];
        if (!$rows) {
            return $result;
        }

        $in  = min(array_map(static fn($r) => strtotime($r->in_time), $rows));
        $outs = array_filter(array_map(static fn($r) => $r->out_time ? strtotime($r->out_time) : null, $rows));
        // Checked out only when no row is still open (a re-tap row without out_time keeps the day open).
        $stillOpen = (bool)array_filter($rows, static fn($r) => empty($r->out_time));
        $out = (!$stillOpen && $outs) ? max($outs) : null;

        $breaks = AttendanceBreak::find()
            ->where(['developer_id' => $devId, 'status' => 1])
            ->andWhere('DATE(break_start) = :d', [':d' => $date])
            ->orderBy(['break_start' => SORT_ASC])
            ->all();

        $end = $out ?? $now;   // measuring window ends at check-out, or "now" while live
        $breakSecs = 0;
        $list = [];
        $open = null;
        foreach ($breaks as $b) {
            $bs = max($in, strtotime($b->break_start));
            $be = $b->break_end ? strtotime($b->break_end) : null;
            if ($be === null) {
                $open = $out === null ? $b : null;
                $be = $end;   // running break counts up to now (or is cut at check-out)
            }
            if ($end !== null && $be !== null) {
                $be = min($be, $end);
            }
            $secs = ($be !== null && $be > $bs) ? $be - $bs : 0;
            $breakSecs += $secs;
            $list[] = ['id' => (int)$b->id, 'start' => strtotime($b->break_start), 'end' => $b->break_end ? strtotime($b->break_end) : null, 'secs' => $secs];
        }

        $span = $end !== null ? max(0, $end - $in) : null;

        $result['in']         = $in;
        $result['out']        = $out;
        $result['breaks']     = $list;
        $result['openBreak']  = $open;
        $result['breakSecs']  = $breakSecs;
        $result['spanSecs']   = $span;
        $result['workedSecs'] = $span !== null ? max(0, $span - $breakSecs) : null;
        $result['state']      = $out !== null ? self::STATE_DONE : ($open ? self::STATE_BREAK : self::STATE_WORKING);
        return $result;
    }

    /**
     * Short-hours LOP for a measured working day:
     *   net ≥ full day → 0   ·   half day ≤ net < full day → 0.5   ·   net < half day → 1
     * Approved permission hours count as worked ($creditMinutes); an approved half-day
     * leave only needs the half-day hours. Returns 0 when the rule is switched off.
     */
    public static function hoursLop(int $workedMinutes, LeaveSettings $s, int $creditMinutes = 0, bool $halfDayLeave = false): float
    {
        if (!(int)$s->track_work_hours) {
            return 0.0;
        }
        $net  = $workedMinutes + max(0, $creditMinutes);
        $full = (int)$s->full_day_minutes;
        $half = (int)$s->half_day_minutes;
        if ($halfDayLeave) {
            return $net >= $half ? 0.0 : 0.5;   // the other half is already the leave
        }
        if ($net >= $full) {
            return 0.0;
        }
        return $net >= $half ? 0.5 : 1.0;
    }

    /** "8h 05m" / "45m" for display. */
    public static function format(?int $secs): string
    {
        if ($secs === null) {
            return '—';
        }
        $m = intdiv(max(0, $secs), 60);
        return $m >= 60 ? sprintf('%dh %02dm', intdiv($m, 60), $m % 60) : $m . 'm';
    }
}
