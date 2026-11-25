<?php

namespace backend\models;

use yii\db\ActiveRecord;

/**
 * Migrated from Yii1: LeaveSettings model
 *
 * Table: leave_settings
 *
 * @property int    $id
 * @property int    $no_of_permissions
 * @property string $duration
 * @property int    $check_in_grace_time
 * @property int    $monthly_allowed_cl
 * @property string $created_date
 * @property int    $created_by
 * @property string $updated_date
 * @property int    $updated_by
 * @property int    $status
 * @property int    $break_allowance_minutes  break time per day that does not count against hours
 * @property int    $full_day_minutes         net working minutes for a full day
 * @property int    $half_day_minutes         net working minutes for a half day
 * @property int    $track_work_hours         1 = short working hours cost LOP
 */
class LeaveSettings extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'leave_settings';
    }

    public function rules(): array
    {
        return [
            [['no_of_permissions', 'duration', 'check_in_grace_time', 'monthly_allowed_cl'], 'required'],
            [['status', 'created_by', 'updated_by'], 'integer'],
            [['no_of_permissions'], 'integer', 'min' => 1, 'max' => 20],
            [['monthly_allowed_cl'], 'integer', 'min' => 1, 'max' => 10],
            [['check_in_grace_time'], 'integer', 'min' => 0, 'max' => 120],
            [['duration'], 'string', 'max' => 20],
            [['created_date', 'updated_date'], 'safe'],
            [['break_allowance_minutes', 'full_day_minutes', 'half_day_minutes', 'track_work_hours'], 'required'],
            [['break_allowance_minutes'], 'integer', 'min' => 0, 'max' => 240],
            [['full_day_minutes'], 'integer', 'min' => 60, 'max' => 960],
            [['half_day_minutes'], 'integer', 'min' => 30, 'max' => 720],
            [['half_day_minutes'], 'compare', 'compareAttribute' => 'full_day_minutes', 'operator' => '<', 'type' => 'number',
                'message' => 'Half-day hours must be less than full-day hours.'],
            [['track_work_hours'], 'boolean'],
        ];
    }

    /** The active settings row, or unsaved defaults when none exists yet. */
    public static function current(): self
    {
        return self::findOne(1) ?? new self([
            'no_of_permissions' => 2, 'duration' => '01:00:00', 'check_in_grace_time' => 10, 'monthly_allowed_cl' => 1,
            'break_allowance_minutes' => 60, 'full_day_minutes' => 480, 'half_day_minutes' => 240, 'track_work_hours' => 1,
            'status' => 1,
        ]);
    }

    public function attributeLabels(): array
    {
        return [
            'id'                  => 'ID',
            'no_of_permissions'   => 'No. of Permissions Allowed Per Month',
            'duration'            => 'Duration Per Permission (in hours)',
            'check_in_grace_time' => 'Check-in Grace Time (in minutes)',
            'monthly_allowed_cl'  => 'Monthly Allowed CL',
            'break_allowance_minutes' => 'Break allowance per day',
            'full_day_minutes'    => 'Full day (net working hours)',
            'half_day_minutes'    => 'Half day (net working hours)',
            'track_work_hours'    => 'Deduct for short working hours',
            'created_date'        => 'Created Date',
            'created_by'          => 'Created By',
            'updated_date'        => 'Updated Date',
            'updated_by'          => 'Updated By',
            'status'              => 'Status',
        ];
    }

    public function getCreatedBy(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Developer::class, ['id' => 'created_by']);
    }

    public function getUpdatedBy(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Developer::class, ['id' => 'updated_by']);
    }
}
