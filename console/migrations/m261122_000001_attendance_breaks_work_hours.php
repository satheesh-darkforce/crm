<?php

use yii\db\Migration;

/**
 * Check-in / break / check-out tracking from the header clock.
 *
 *  - attendance_break: one row per break, tied to the day's attendance (check-in) row.
 *  - dailyattendance: worked_minutes / break_minutes / break_count from WorkTime, and
 *    hours_lop — the short-hours LOP the nightly processor applies (0, 0.5 or 1).
 *  - leave_settings: break allowance and the full-day / half-day net working hours
 *    behind hours_lop, with a switch to turn the hours rule off.
 *
 * Additive and safe to re-run.
 */
class m261122_000001_attendance_breaks_work_hours extends Migration
{
    public function safeUp()
    {
        if ($this->db->getTableSchema('{{%attendance_break}}', true) === null) {
            $this->createTable('{{%attendance_break}}', [
                'id'            => $this->bigPrimaryKey(),
                'attendance_id' => $this->bigInteger()->notNull()->comment('attendance (check-in) row'),
                'developer_id'  => $this->bigInteger()->notNull(),
                'break_start'   => $this->dateTime()->notNull(),
                'break_end'     => $this->dateTime()->null()->comment('NULL while the break is running'),
                'start_ip'      => $this->string(64)->null(),
                'end_ip'        => $this->string(64)->null(),
                'ended_by'      => $this->tinyInteger()->notNull()->defaultValue(1)->comment('1=employee, 2=auto at check-out'),
                'status'        => $this->tinyInteger()->notNull()->defaultValue(1),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $this->createIndex('idx-attendance_break-attendance', '{{%attendance_break}}', 'attendance_id');
            $this->createIndex('idx-attendance_break-dev_start', '{{%attendance_break}}', ['developer_id', 'break_start']);
            $this->addForeignKey('fk-attendance_break-attendance', '{{%attendance_break}}', 'attendance_id', '{{%attendance}}', 'id', 'CASCADE', 'CASCADE');
        }

        $daily = $this->db->getTableSchema('{{%dailyattendance}}', true)->columnNames;
        if (!in_array('worked_minutes', $daily, true)) {
            $this->addColumn('{{%dailyattendance}}', 'worked_minutes', $this->integer()->null()->comment('net: check-out − check-in − breaks'));
        }
        if (!in_array('break_minutes', $daily, true)) {
            $this->addColumn('{{%dailyattendance}}', 'break_minutes', $this->integer()->notNull()->defaultValue(0));
        }
        if (!in_array('break_count', $daily, true)) {
            $this->addColumn('{{%dailyattendance}}', 'break_count', $this->smallInteger()->notNull()->defaultValue(0));
        }
        if (!in_array('hours_lop', $daily, true)) {
            $this->addColumn('{{%dailyattendance}}', 'hours_lop', $this->decimal(3, 1)->notNull()->defaultValue(0)->comment('short working hours LOP: 0 / 0.5 / 1'));
        }

        $settings = $this->db->getTableSchema('{{%leave_settings}}', true)->columnNames;
        if (!in_array('break_allowance_minutes', $settings, true)) {
            $this->addColumn('{{%leave_settings}}', 'break_allowance_minutes', $this->integer()->notNull()->defaultValue(60));
        }
        if (!in_array('full_day_minutes', $settings, true)) {
            $this->addColumn('{{%leave_settings}}', 'full_day_minutes', $this->integer()->notNull()->defaultValue(480));
        }
        if (!in_array('half_day_minutes', $settings, true)) {
            $this->addColumn('{{%leave_settings}}', 'half_day_minutes', $this->integer()->notNull()->defaultValue(240));
        }
        if (!in_array('track_work_hours', $settings, true)) {
            $this->addColumn('{{%leave_settings}}', 'track_work_hours', $this->tinyInteger()->notNull()->defaultValue(1)->comment('1 = short hours cost LOP'));
        }
    }

    public function safeDown()
    {
        foreach (['break_allowance_minutes', 'full_day_minutes', 'half_day_minutes', 'track_work_hours'] as $c) {
            $this->dropColumn('{{%leave_settings}}', $c);
        }
        foreach (['worked_minutes', 'break_minutes', 'break_count', 'hours_lop'] as $c) {
            $this->dropColumn('{{%dailyattendance}}', $c);
        }
        $this->dropTable('{{%attendance_break}}');
    }
}
