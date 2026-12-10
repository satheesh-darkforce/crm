<?php

use yii\db\Migration;

/**
 * Project stages for converted leads (Projects board):
 * 1 Project Confirmation → 2 Material Dispatched → 3 Installation Scheduled →
 * 4 Installation in Progress → 5 Client Handover → 6 Project Closed.
 *
 * Leads already converted start at Project Confirmation.
 */
class m261201_000001_lead_project_stage extends Migration
{
    public function safeUp()
    {
        $table = $this->db->getTableSchema('{{%lead}}', true);
        if (!isset($table->columns['project_stage'])) {
            $this->addColumn('{{%lead}}', 'project_stage', $this->tinyInteger()->null()->comment('Project stage after conversion, see Lead::projectStageOptions()'));
        }
        if (!isset($table->columns['project_stage_date'])) {
            $this->addColumn('{{%lead}}', 'project_stage_date', $this->dateTime()->null()->comment('When project_stage last changed'));
        }
        $this->update('{{%lead}}', ['project_stage' => 1, 'project_stage_date' => new \yii\db\Expression('converted_date_time')],
            ['and', ['lead_status' => 5], ['project_stage' => null]]);
    }

    public function safeDown()
    {
        $this->dropColumn('{{%lead}}', 'project_stage_date');
        $this->dropColumn('{{%lead}}', 'project_stage');
    }
}
