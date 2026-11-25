<?php

namespace backend\models;

use yii\db\ActiveRecord;

/**
 * One break taken during a checked-in day (header clock → Break / End break).
 *
 * Table: attendance_break
 *
 * @property int    $id
 * @property int    $attendance_id  the day's attendance (check-in) row
 * @property int    $developer_id
 * @property string $break_start
 * @property string|null $break_end  NULL while the break is running
 * @property string|null $start_ip
 * @property string|null $end_ip
 * @property int    $ended_by       1 = employee, 2 = closed automatically at check-out
 * @property int    $status
 */
class AttendanceBreak extends ActiveRecord
{
    public const ENDED_BY_EMPLOYEE = 1;
    public const ENDED_BY_CHECKOUT = 2;

    public static function tableName(): string
    {
        return 'attendance_break';
    }

    public function rules(): array
    {
        return [
            [['attendance_id', 'developer_id', 'break_start'], 'required'],
            [['attendance_id', 'developer_id', 'ended_by', 'status'], 'integer'],
            [['break_start', 'break_end'], 'safe'],
            [['start_ip', 'end_ip'], 'string', 'max' => 64],
            [['status'], 'default', 'value' => 1],
            [['ended_by'], 'default', 'value' => self::ENDED_BY_EMPLOYEE],
        ];
    }

    public function getAttendance(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Attendance::class, ['id' => 'attendance_id']);
    }

    public function getDeveloper(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Developer::class, ['id' => 'developer_id']);
    }
}
