<?php

namespace backend\models;

use Yii;
use yii\db\ActiveRecord;
use yii\web\IdentityInterface;

/**
 * Migrated from Yii1: User model + UserIdentity component
 *
 * Table: user  (PK: user_id — bigint, NOT auto-named 'id')
 *
 * User types (usertype column):
 *   1 = Admin
 *   2 = Developer
 *   3 = Client
 *   4 = Sub-admin
 *
 * Password storage:
 *   - Legacy Yii1 data: MD5 hash (32 chars)
 *   - Passwords:        SHA1 hashing (same as Yii1 application)
 *
 * @property int    $user_id
 * @property string $username
 * @property string $password
 * @property int    $usertype
 * @property string $last_password_changed_date
 * @property int    $force_password_change
 * @property int    $status
 * @property int    $is_tester
 */
class User extends ActiveRecord implements IdentityInterface
{
    const STATUS_ACTIVE   = 1;
    const STATUS_INACTIVE = 0;

    const TYPE_ADMIN     = 1;
    const TYPE_DEVELOPER = 2;
    const TYPE_CLIENT    = 3;
    const TYPE_SUBADMIN  = 4;

    /** Login names: start with a letter or digit, then letters, digits, . _ - @ (3–50). */
    public const USERNAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._@-]{2,49}$/';
    public const PASSWORD_MIN = 8;

    public static function tableName(): string
    {
        return 'user';
    }

    public function rules(): array
    {
        return [
            [['username'], 'trim'],
            [['username', 'password', 'usertype', 'status'], 'required'],
            [['username'], 'match', 'pattern' => self::USERNAME_PATTERN, 'when' => fn($m) => $m->isNewRecord || $m->isAttributeChanged('username'),
                'message' => 'Username: 3–50 characters — letters, numbers, dot, dash, underscore or @, no spaces.'],
            [['usertype', 'status', 'force_password_change', 'is_tester'], 'integer'],
            [['last_password_changed_date'], 'safe'],
            [['username'], 'string', 'max' => 50],
            [['password'], 'string', 'max' => 200],
            [['username'], 'unique', 'message' => 'The username "{value}" is already taken.'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'user_id'  => 'User ID',
            'username' => 'Username',
            'usertype' => 'User Type',
            'status'   => 'Status',
        ];
    }

    // ── IdentityInterface ────────────────────────────────────────────────────

    public static function findIdentity($id): ?static
    {
        return static::findOne(['user_id' => $id, 'status' => self::STATUS_ACTIVE]);
    }

    /**
     * Finds identity by API Bearer token.
     * Looks up the crm_token table — migrated from Yii1 CrmToken / WebserviceForm::checkToken().
     */
    public static function findIdentityByAccessToken($token, $type = null): ?static
    {
        $crmToken = CrmToken::findOne(['token' => $token, 'status' => 1]);
        if (!$crmToken) {
            return null;
        }
        return static::findOne(['user_id' => $crmToken->user_id, 'status' => self::STATUS_ACTIVE]);
    }

    public function getId(): int|string
    {
        return $this->user_id;
    }

    public function getAuthKey(): string
    {
        return md5($this->user_id . $this->username . $this->password);
    }

    public function validateAuthKey($authKey): bool
    {
        return $this->getAuthKey() === $authKey;
    }

    // ── Authentication ───────────────────────────────────────────────────────

    public static function findByUsername(string $username): ?static
    {
        return static::findOne(['username' => $username, 'status' => self::STATUS_ACTIVE]);
    }

    /**
     * Checks a password. New passwords are bcrypt hashes; accounts from the old system
     * still hold unsalted SHA-1 and keep working until their next login rehashes them.
     */
    public function validatePassword(string $password): bool
    {
        $hash = (string) $this->password;
        if ($password === '' || $hash === '') {
            return false;
        }
        if (str_starts_with($hash, '$2y$')) {
            return Yii::$app->security->validatePassword($password, $hash);
        }
        return hash_equals($hash, sha1($password));
    }

    /**
     * SECURITY: whether $me may change this login's username or password (or reset it).
     * Employee / HR and client logins: anyone allowed on the screen. An Admin login: an Admin
     * or Super admin. A Super admin login: a Super admin. So HR cannot take over an Admin.
     */
    public function mayBeManagedBy(?self $me): bool
    {
        if (!$me) {
            return false;
        }
        if ((int)$me->user_id === (int)$this->user_id) {
            return true;
        }
        return match ((int)$this->usertype) {
            self::TYPE_ADMIN    => $me->isAdmin(),
            self::TYPE_SUBADMIN => $me->isAdmin() || $me->isSubAdmin(),
            default             => true,
        };
    }

    /** True while the stored hash is the old SHA-1 kind. */
    public function needsRehash(): bool
    {
        return !str_starts_with((string) $this->password, '$2y$');
    }

    /** Stores a bcrypt hash and the change date. */
    public function setPassword(string $password): void
    {
        $this->password = Yii::$app->security->generatePasswordHash($password, 12);
        if ($this->hasAttribute('last_password_changed_date')) {
            $this->last_password_changed_date = date('Y-m-d H:i:s');
        }
    }

    /** Why a new password is not acceptable, or null when it is fine. */
    public static function passwordProblem(string $password, ?string $username = null): ?string
    {
        if (mb_strlen($password) < self::PASSWORD_MIN) {
            return 'The password must be at least ' . self::PASSWORD_MIN . ' characters.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'The password must contain at least one letter and one number.';
        }
        if ($username !== null && $username !== '' && strcasecmp($password, $username) === 0) {
            return 'The password cannot be the same as the username.';
        }
        return null;
    }

    /** A random password that passes passwordProblem() (no look-alike characters). */
    public static function generatePassword(int $length = 10): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits  = '23456789';
        $all     = $letters . $digits;
        $p = $letters[random_int(0, strlen($letters) - 1)] . $digits[random_int(0, 7)];
        while (strlen($p) < $length) {
            $p .= $all[random_int(0, strlen($all) - 1)];
        }
        return str_shuffle($p);
    }

    // ── API Token Management ─────────────────────────────────────────────────

    /**
     * Issues a new API Bearer token stored in crm_token table.
     * Migrated from Yii1: WebserviceController::actionLogin() token generation.
     */
    public function generateApiToken(?string $deviceType = null, ?string $deviceId = null, ?string $pushId = null): string
    {
        if ($deviceId) {
            CrmToken::updateAll(['status' => 0], ['user_id' => $this->user_id, 'device_id' => $deviceId]);
        }

        $token             = Yii::$app->security->generateRandomString(64);
        $crmToken          = new CrmToken();
        $crmToken->user_id    = $this->user_id;
        $crmToken->token      = $token;
        $crmToken->device_type = $deviceType ? (int)$deviceType : null;
        $crmToken->device_id  = $deviceId;
        $crmToken->push_id    = $pushId;
        $crmToken->created_at = date('Y-m-d H:i:s');
        $crmToken->status     = 1;
        $crmToken->save(false);

        return $token;
    }

    public function revokeApiToken(): void
    {
        CrmToken::updateAll(['status' => 0], ['user_id' => $this->user_id, 'status' => 1]);
    }

    // ── Relations ────────────────────────────────────────────────────────────

    public function getDeveloper(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Developer::class, ['user_id' => 'user_id']);
    }

    public function getEmployee(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Employee::class, ['user_id' => 'user_id']);
    }

    public function getAdmin(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Admin::class, ['user_id' => 'user_id']);
    }

    public function getClient(): \yii\db\ActiveQuery
    {
        return $this->hasOne(ClientModel::class, ['user_id' => 'user_id']);
    }

    public function getCrmTokens(): \yii\db\ActiveQuery
    {
        return $this->hasMany(CrmToken::class, ['user_id' => 'user_id']);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    public function isAdmin(): bool     { return (int)$this->usertype === self::TYPE_ADMIN; }
    public function isDeveloper(): bool { return (int)$this->usertype === self::TYPE_DEVELOPER; }
    public function isClient(): bool    { return (int)$this->usertype === self::TYPE_CLIENT; }
    public function isSubAdmin(): bool  { return (int)$this->usertype === self::TYPE_SUBADMIN; }

    /**
     * Returns the developer.id for this user (via the developer relation).
     * Works for any user type that has a linked developer record (admin, developer, sub-admin).
     */
    public function getDeveloperId(): ?int
    {
        $dev = $this->developer;
        return $dev ? (int)$dev->id : null;
    }

    /**
     * The person's name for screens — employee name, admin first/last name or client
     * name, falling back to the username. Retired logins ("… - deleted @…") read "(deleted)".
     */
    public function displayName(): string
    {
        return self::displayNames([(int)$this->user_id])[(int)$this->user_id] ?? (string)$this->username;
    }

    /** user_id => display name for many users in three queries (lists, filters, columns). */
    public static function displayNames(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$ids) {
            return [];
        }
        $names = [];
        foreach (self::find()->select(['user_id', 'username'])->where(['user_id' => $ids])->asArray()->all() as $u) {
            $names[(int)$u['user_id']] = preg_replace('/\s*-\s*deleted\s*@.*$/i', ' (deleted)', (string)$u['username']);
        }
        foreach (ClientModel::find()->select(['user_id', 'client_name'])->where(['user_id' => $ids])->asArray()->all() as $c) {
            if (trim((string)$c['client_name']) !== '') { $names[(int)$c['user_id']] = trim($c['client_name']); }
        }
        foreach (Admin::find()->select(['user_id', 'first_name', 'last_name'])->where(['user_id' => $ids])->asArray()->all() as $a) {
            $n = trim($a['first_name'] . ' ' . $a['last_name']);
            if ($n !== '') { $names[(int)$a['user_id']] = $n; }
        }
        foreach (Developer::find()->select(['user_id', 'developer_name'])->where(['user_id' => $ids])->asArray()->all() as $d) {
            if (trim((string)$d['developer_name']) !== '') { $names[(int)$d['user_id']] = trim($d['developer_name']); }
        }
        return $names;
    }

    public function getTypeName(): string
    {
        return match ((int)$this->usertype) {
            self::TYPE_ADMIN     => 'Super admin',
            self::TYPE_DEVELOPER => 'Developer',
            self::TYPE_CLIENT    => 'Client',
            self::TYPE_SUBADMIN  => 'Admin',
            default              => 'Unknown',
        };
    }
}
