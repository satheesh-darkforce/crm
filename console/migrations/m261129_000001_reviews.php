<?php

use yii\db\Migration;

/**
 * Reviews module — the ReviewHub schema brought into the CRM.
 *
 *  review_page        ReviewHub `clients`: a public review page (branding, services, topics,
 *                     Google review link, complaint-alert email, "Google for all" option).
 *                     Renamed because `client` already means a CRM customer here.
 *  review_submission  ReviewHub `submissions`: one rating / review / complaint, same columns and
 *                     indexes, plus links to the CRM client, invoice and review request.
 *  review_request     New: a personal review link sent to a CRM client (optionally for an
 *                     invoice), so the submission is linked back to that client.
 *
 * ReviewHub `users` / roles are not copied: CRM logins and RBAC (review/* routes) are used.
 * A default page for the company is created. Additive; safe to re-run.
 */
class m261129_000001_reviews extends Migration
{
    private function opts(): ?string
    {
        return $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null;
    }

    private function exists(string $table): bool
    {
        return $this->db->getTableSchema($table, true) !== null;
    }

    public function safeUp()
    {
        if (!$this->exists('{{%review_page}}')) {
            $this->createTable('{{%review_page}}', [
                'id'             => $this->bigPrimaryKey(),
                'name'           => $this->string(150)->notNull(),
                'slug'           => $this->string(80)->notNull()->unique(),
                'tagline'        => $this->string(200)->null(),
                'logo_path'      => $this->string(255)->null(),
                'color_primary'  => $this->string(7)->notNull()->defaultValue('#1f2a44'),
                'color_accent'   => $this->string(7)->notNull()->defaultValue('#3f8f5f'),
                'google_url'     => $this->string(500)->null(),
                'services'       => $this->text()->null(),
                'topics'         => $this->text()->null(),
                'alert_email'    => $this->string(255)->null(),
                'google_for_all' => $this->tinyInteger()->notNull()->defaultValue(0),
                'active'         => $this->tinyInteger()->notNull()->defaultValue(1),
                'status'         => $this->tinyInteger()->notNull()->defaultValue(1)->comment('0 = deleted (soft delete)'),
                'created_at'     => $this->dateTime()->notNull(),
                'created_by'     => $this->bigInteger()->null(),
                'updated_at'     => $this->dateTime()->null(),
                'updated_by'     => $this->bigInteger()->null(),
            ], $this->opts());
        }

        if (!$this->exists('{{%review_request}}')) {
            $this->createTable('{{%review_request}}', [
                'id'             => $this->bigPrimaryKey(),
                'review_page_id' => $this->bigInteger()->notNull(),
                'client_id'      => $this->bigInteger()->null(),
                'invoice_id'     => $this->bigInteger()->null(),
                'token'          => $this->string(40)->notNull()->unique(),
                'customer_name'  => $this->string(120)->null(),
                'customer_phone' => $this->string(30)->null(),
                'channel'        => $this->string(10)->notNull()->defaultValue('link')->comment('link | whatsapp | email'),
                'opened_at'      => $this->dateTime()->null(),
                'submission_id'  => $this->bigInteger()->null(),
                'status'         => $this->tinyInteger()->notNull()->defaultValue(1),
                'created_at'     => $this->dateTime()->notNull(),
                'created_by'     => $this->bigInteger()->null(),
            ], $this->opts());
            $this->createIndex('idx_rreq_client', '{{%review_request}}', 'client_id');
            $this->createIndex('idx_rreq_invoice', '{{%review_request}}', 'invoice_id');
            $this->addForeignKey('fk_rreq_page', '{{%review_request}}', 'review_page_id', '{{%review_page}}', 'id', 'CASCADE', 'CASCADE');
            $this->addForeignKey('fk_rreq_client', '{{%review_request}}', 'client_id', '{{%client}}', 'id', 'SET NULL', 'CASCADE');
            $this->addForeignKey('fk_rreq_invoice', '{{%review_request}}', 'invoice_id', '{{%invoice}}', 'id', 'SET NULL', 'CASCADE');
        }

        if (!$this->exists('{{%review_submission}}')) {
            $this->createTable('{{%review_submission}}', [
                'id'                => $this->bigPrimaryKey(),
                'review_page_id'    => $this->bigInteger()->notNull(),
                'branch'            => $this->string(80)->null(),
                'rating'            => $this->tinyInteger()->notNull(),
                'services'          => $this->text()->null(),
                'topics'            => $this->text()->null(),
                'message'           => $this->text()->null(),
                'customer_name'     => $this->string(120)->null(),
                'customer_phone'    => $this->string(30)->null(),
                'project_name'      => $this->string(150)->null(),
                'google_clicked'    => $this->tinyInteger()->notNull()->defaultValue(0),
                'status'            => $this->string(10)->notNull()->defaultValue('new')->comment('new | contacted | resolved'),
                'staff_notes'       => $this->text()->null(),
                'ip_hash'           => $this->string(64)->null(),
                // CRM links
                'client_id'         => $this->bigInteger()->null(),
                'invoice_id'        => $this->bigInteger()->null(),
                'review_request_id' => $this->bigInteger()->null(),
                'created_at'        => $this->dateTime()->notNull(),
                'updated_at'        => $this->dateTime()->null(),
                'updated_by'        => $this->bigInteger()->null(),
            ], $this->opts());
            // Same indexes as ReviewHub, plus the CRM links.
            $this->createIndex('idx_rsub_page_date', '{{%review_submission}}', ['review_page_id', 'created_at']);
            $this->createIndex('idx_rsub_page_rating', '{{%review_submission}}', ['review_page_id', 'rating']);
            $this->createIndex('idx_rsub_client', '{{%review_submission}}', 'client_id');
            $this->createIndex('idx_rsub_status', '{{%review_submission}}', ['status', 'rating']);
            $this->addForeignKey('fk_rsub_page', '{{%review_submission}}', 'review_page_id', '{{%review_page}}', 'id', 'CASCADE', 'CASCADE');
            $this->addForeignKey('fk_rsub_client', '{{%review_submission}}', 'client_id', '{{%client}}', 'id', 'SET NULL', 'CASCADE');
            $this->addForeignKey('fk_rsub_invoice', '{{%review_submission}}', 'invoice_id', '{{%invoice}}', 'id', 'SET NULL', 'CASCADE');
            $this->addForeignKey('fk_rsub_request', '{{%review_submission}}', 'review_request_id', '{{%review_request}}', 'id', 'SET NULL', 'CASCADE');
        }

        // Default page for the company (fill in the Google review link under Reviews → Review pages).
        $hasPage = (new \yii\db\Query())->from('{{%review_page}}')->exists($this->db);
        if (!$hasPage) {
            // Company details as the backend sees them: params['company'] + Company Settings overrides.
            $backendParams = Yii::getAlias('@backend/config/params.php', false);
            $company = $backendParams && is_file($backendParams) ? ((require $backendParams)['company'] ?? []) : [];
            if ($this->exists('{{%app_setting}}')) {
                foreach ((new \yii\db\Query())->select(['key', 'value'])->from('{{%app_setting}}')->where(['like', 'key', 'company.%', false])->all($this->db) as $row) {
                    if ((string) $row['value'] !== '') {
                        $company[substr($row['key'], 8)] = $row['value'];
                    }
                }
            }
            $name    = (string) ($company['name'] ?? (Yii::$app->params['app.name'] ?? 'Our company'));
            $slug    = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-') ?: 'reviews';
            $services = (new \yii\db\Query())->select('name')->from('{{%product_category}}')->where(['status' => 1])->orderBy(['sort_order' => SORT_ASC])->column($this->db);
            $this->insert('{{%review_page}}', [
                'name'          => $name,
                'slug'          => $slug,
                'tagline'       => $company['tagline'] ?? null,
                'logo_path'     => $company['logo'] ?? null,
                'color_primary' => '#1f2a44',
                'color_accent'  => '#3f8f5f',
                'services'      => $services ? implode("\n", $services) : null,
                'topics'        => "Quality of work\nCompleted on time\nDesign & planning\nInstallation team\nMaterials used\nCommunication\nBudget & pricing\nAfter-sales support",
                'alert_email'   => !empty($company['email']) ? $company['email'] : null,
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public function safeDown()
    {
        $this->dropTable('{{%review_submission}}');
        $this->dropTable('{{%review_request}}');
        $this->dropTable('{{%review_page}}');
    }
}
