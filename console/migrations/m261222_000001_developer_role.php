<?php

use yii\db\Migration;

/**
 * Four login roles (Developer::ROLES): Super admin, Admin, Employee, HR.
 *
 *  - developer.role: 'employee' | 'hr' for employee logins; 'admin' / 'superadmin'
 *    mirror user.usertype 4 / 1. Existing rows are filled from user.usertype.
 *  - Menus now come from the role, so the old per-person ticks left over from the
 *    removed Sales / Accounts / Marketing / Field presets are cleared. The old values
 *    are kept in developer_access_backup, and safeDown() puts them back.
 */
class m261222_000001_developer_role extends Migration
{
    public function safeUp()
    {
        $table = $this->db->getTableSchema('{{%developer}}', true);
        if (!isset($table->columns['role'])) {
            // Added last: MariaDB adds it in place, no table rebuild.
            $this->addColumn('{{%developer}}', 'role',
                $this->string(20)->notNull()->defaultValue('employee')->comment('employee | hr | admin | superadmin'));
        }
        $this->execute(
            "UPDATE {{%developer}} d JOIN {{%user}} u ON u.user_id = d.user_id
             SET d.role = CASE u.usertype WHEN 1 THEN 'superadmin' WHEN 4 THEN 'admin'
                                          ELSE IF(d.role = 'hr', 'hr', 'employee') END"
        );

        if ($this->db->getTableSchema('{{%developer_access_backup}}', true) === null) {
            $this->createTable('{{%developer_access_backup}}', [
                'developer_id'       => $this->bigInteger()->notNull(),
                'access_permissions' => $this->text(),
                'saved_at'           => $this->dateTime()->notNull(),
                'PRIMARY KEY(developer_id)',
            ]);
        }
        $this->execute(
            "INSERT IGNORE INTO {{%developer_access_backup}} (developer_id, access_permissions, saved_at)
             SELECT id, access_permissions, NOW() FROM {{%developer}}
             WHERE access_permissions IS NOT NULL AND access_permissions <> ''"
        );
        $this->update('{{%developer}}', ['access_permissions' => ''], ['<>', 'access_permissions', '']);
    }

    public function safeDown()
    {
        if ($this->db->getTableSchema('{{%developer_access_backup}}', true) !== null) {
            $this->execute(
                "UPDATE {{%developer}} d JOIN {{%developer_access_backup}} b ON b.developer_id = d.id
                 SET d.access_permissions = b.access_permissions"
            );
            $this->dropTable('{{%developer_access_backup}}');
        }
        $this->dropColumn('{{%developer}}', 'role');
    }
}
