<?php

namespace backend\components;

use backend\models\Attendance;
use backend\models\AttendanceBreak;
use backend\models\Developer;
use backend\models\LeaveSettings;
use common\components\AttendanceProcessor;
use common\components\WorkTime;
use Yii;

/**
 * Header clock: check in → (break ↔ resume)* → check out, for the signed-in employee.
 *
 * Every action runs in a transaction holding a row lock on the developer, so a
 * double-click or a second open tab can never create two check-ins or two open
 * breaks. Each returns ['ok' => bool, 'message' => string, 'state' => state()].
 * Check-out also processes the day at once, so My Attendance / Monthly Attendance
 * show the worked hours straight away (the nightly job re-runs it anyway).
 */
class AttendanceClock
{
    /** Employee profile of the signed-in user, or null (admins without one get no clock). */
    public static function currentDeveloper(): ?Developer
    {
        $user = Yii::$app->user->identity;
        if (!$user || !method_exists($user, 'getDeveloperId') || !($id = $user->getDeveloperId())) {
            return null;
        }
        return Developer::findOne(['id' => $id, 'status' => 1]);
    }

    /** Today's clock for the header (JSON-safe). */
    public static function state(Developer $dev): array
    {
        $now = time();
        $wt  = WorkTime::forDay((int)$dev->id, date('Y-m-d', $now), $now);
        $s   = LeaveSettings::current();
        $allowance = (int)$s->break_allowance_minutes * 60;

        return [
            'state'          => $wt['state'],
            'serverNow'      => $now,
            'checkIn'        => $wt['in'],
            'checkOut'       => $wt['out'],
            'workedSecs'     => $wt['workedSecs'] ?? 0,
            'breakSecs'      => $wt['breakSecs'],
            'breakStart'     => $wt['openBreak'] ? strtotime($wt['openBreak']->break_start) : null,
            'breakAllowance' => $allowance,
            'fullDaySecs'    => (int)$s->full_day_minutes * 60,
            'breaks'         => array_map(static fn($b) => ['start' => $b['start'], 'end' => $b['end'], 'secs' => $b['secs']], $wt['breaks']),
        ];
    }

    public static function checkIn(Developer $dev): array
    {
        return self::locked($dev, function () use ($dev) {
            $wt = WorkTime::forDay((int)$dev->id, date('Y-m-d'));
            if ($wt['state'] === WorkTime::STATE_DONE) {
                return [false, 'You have already checked out for today.'];
            }
            if ($wt['state'] !== WorkTime::STATE_NONE) {
                return [false, 'You are already checked in.'];
            }
            $a = new Attendance([
                'developer_id' => $dev->id,
                'in_time'      => date('Y-m-d H:i:s'),
                'in_ip'        => self::ip(),
                'status'       => 1,
            ]);
            return $a->save() ? [true, 'Checked in at ' . date('h:i A') . '. Have a good day!'] : [false, 'Could not check you in. Please try again.'];
        });
    }

    public static function startBreak(Developer $dev): array
    {
        return self::locked($dev, function () use ($dev) {
            $wt = WorkTime::forDay((int)$dev->id, date('Y-m-d'));
            if ($wt['state'] === WorkTime::STATE_BREAK) {
                return [false, 'You are already on a break.'];
            }
            if ($wt['state'] !== WorkTime::STATE_WORKING) {
                return [false, $wt['state'] === WorkTime::STATE_DONE ? 'You have checked out for today.' : 'Check in before taking a break.'];
            }
            $open = self::openAttendance((int)$dev->id);
            $b = new AttendanceBreak([
                'attendance_id' => $open ? $open->id : $wt['attendance']->id,
                'developer_id'  => $dev->id,
                'break_start'   => date('Y-m-d H:i:s'),
                'start_ip'      => self::ip(),
            ]);
            return $b->save() ? [true, 'Break started at ' . date('h:i A') . '.'] : [false, 'Could not start the break. Please try again.'];
        });
    }

    public static function endBreak(Developer $dev): array
    {
        return self::locked($dev, function () use ($dev) {
            $wt = WorkTime::forDay((int)$dev->id, date('Y-m-d'));
            if ($wt['state'] !== WorkTime::STATE_BREAK || !$wt['openBreak']) {
                return [false, 'You are not on a break.'];
            }
            $b = $wt['openBreak'];
            $b->break_end = date('Y-m-d H:i:s');
            $b->end_ip    = self::ip();
            $b->ended_by  = AttendanceBreak::ENDED_BY_EMPLOYEE;
            $b->save(false);
            $mins = max(1, (int)round((strtotime($b->break_end) - strtotime($b->break_start)) / 60));
            return [true, 'Welcome back — that break was ' . $mins . ' min.'];
        });
    }

    public static function checkOut(Developer $dev): array
    {
        $res = self::locked($dev, function () use ($dev) {
            $wt = WorkTime::forDay((int)$dev->id, date('Y-m-d'));
            if ($wt['state'] === WorkTime::STATE_NONE) {
                return [false, 'You have not checked in today.'];
            }
            if ($wt['state'] === WorkTime::STATE_DONE) {
                return [false, 'You have already checked out for today.'];
            }
            $now = date('Y-m-d H:i:s');
            // A running break ends with the day.
            if ($wt['openBreak']) {
                $b = $wt['openBreak'];
                $b->break_end = $now;
                $b->end_ip    = self::ip();
                $b->ended_by  = AttendanceBreak::ENDED_BY_CHECKOUT;
                $b->save(false);
            }
            Attendance::updateAll(['out_time' => $now, 'out_ip' => self::ip()], [
                'and', ['developer_id' => $dev->id, 'status' => 1, 'out_time' => null], ['>=', 'in_time', date('Y-m-d 00:00:00')],
            ]);
            $done = WorkTime::forDay((int)$dev->id, date('Y-m-d'));
            return [true, 'Checked out at ' . date('h:i A') . ' — you worked ' . WorkTime::format($done['workedSecs']) . ' today.'];
        });

        if ($res['ok']) {
            try {
                AttendanceProcessor::processDate(date('Y-m-d'), (int)$dev->id);
            } catch (\Throwable $e) {
                Yii::error('Processing attendance after check-out failed: ' . $e->getMessage(), __METHOD__);
            }
        }
        return $res;
    }

    /** Today's attendance row still waiting for a check-out. */
    private static function openAttendance(int $devId): ?Attendance
    {
        return Attendance::find()
            ->where(['developer_id' => $devId, 'status' => 1, 'out_time' => null])
            ->andWhere('DATE(in_time) = :d', [':d' => date('Y-m-d')])
            ->orderBy(['id' => SORT_DESC])
            ->one();
    }

    /** Runs $fn under a developer row lock; $fn returns [bool ok, string message]. */
    private static function locked(Developer $dev, callable $fn): array
    {
        $db = Yii::$app->db;
        $tx = $db->beginTransaction();
        try {
            $db->createCommand('SELECT id FROM developer WHERE id = :id FOR UPDATE', [':id' => $dev->id])->queryScalar();
            [$ok, $message] = $fn();
            $ok ? $tx->commit() : $tx->rollBack();
        } catch (\Throwable $e) {
            $tx->rollBack();
            Yii::error('Attendance clock failed: ' . $e->getMessage(), __METHOD__);
            [$ok, $message] = [false, 'Something went wrong. Please try again.'];
        }
        return ['ok' => $ok, 'message' => $message, 'state' => self::state($dev)];
    }

    private static function ip(): ?string
    {
        return Yii::$app->request instanceof \yii\web\Request ? Yii::$app->request->userIP : null;
    }
}
