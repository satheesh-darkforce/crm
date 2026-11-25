<?php

namespace backend\models;

use Yii;
use yii\base\Model;

/**
 * Login form
 */
class LoginForm extends Model
{
    public $username;
    public $password;
    public $rememberMe = true;

    private $_user;

    /** Wrong passwords allowed for one account from one IP, and from one IP overall, per window. */
    private const MAX_ACCOUNT_FAILURES = 5;
    private const MAX_IP_FAILURES      = 20;
    private const LOCK_SECONDS         = 900;   // 15 minutes


    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['username'], 'trim'],
            // username and password are both required
            [['username', 'password'], 'required'],
            // rememberMe must be a boolean value
            ['rememberMe', 'boolean'],
            // password is validated by validatePassword()
            ['password', 'validatePassword'],
        ];
    }

    /**
     * Validates the password.
     * This method serves as the inline validation for password.
     *
     * @param string $attribute the attribute currently being validated
     * @param array $params the additional name-value pairs given in the rule
     */
    public function validatePassword($attribute, $params)
    {
        if ($this->hasErrors()) {
            return;
        }
        // Brute-force guard: checked before the password so a locked-out guesser learns nothing.
        if ($wait = $this->lockedFor()) {
            $this->addError($attribute, 'Too many wrong attempts. Please try again in ' . max(1, (int)ceil($wait / 60)) . ' minute(s).');
            return;
        }
        $user = $this->getUser();
        if (!$user || !$user->validatePassword($this->password)) {
            $this->recordFailure();
            $this->addError($attribute, 'Incorrect username or password.');
            return;
        }
        Yii::$app->cache->delete($this->accountKey());
    }

    /** Seconds until this account (from this IP) or this IP may try again; 0 when allowed. */
    private function lockedFor(): int
    {
        $wait = 0;
        foreach ([[$this->accountKey(), self::MAX_ACCOUNT_FAILURES], [$this->ipKey(), self::MAX_IP_FAILURES]] as [$key, $max]) {
            $entry = Yii::$app->cache->get($key);
            if (is_array($entry) && $entry['n'] >= $max) {
                $wait = max($wait, $entry['until'] - time());
            }
        }
        return max(0, $wait);
    }

    private function recordFailure(): void
    {
        foreach ([$this->accountKey(), $this->ipKey()] as $key) {
            $entry = Yii::$app->cache->get($key);
            $entry = is_array($entry) && $entry['until'] > time() ? $entry : ['n' => 0];
            $entry['n']++;
            $entry['until'] = time() + self::LOCK_SECONDS;   // window restarts with each failure
            Yii::$app->cache->set($key, $entry, self::LOCK_SECONDS);
        }
    }

    private function accountKey(): string
    {
        return 'login-fail:' . sha1(mb_strtolower((string)$this->username) . '|' . $this->clientIp());
    }

    private function ipKey(): string
    {
        return 'login-fail-ip:' . sha1($this->clientIp());
    }

    private function clientIp(): string
    {
        return Yii::$app->request instanceof \yii\web\Request ? (string)Yii::$app->request->userIP : 'cli';
    }

    /**
     * Logs in a user using the provided username and password.
     *
     * @return bool whether the user is logged in successfully
     */
    public function login()
    {
        if ($this->validate()) {
            // Always pass duration=0: no persistent identity cookie is issued.
            // The session is the only lifetime, and authTimeout (set on the
            // user component) enforces idle-based auto-logout. Issuing a
            // remember-me cookie here would defeat that — Yii's
            // renewAuthStatus() would call loginByCookie() right after the
            // timeout logout and silently revive the session.
            $user = $this->getUser();
            // Old SHA-1 password: store it as bcrypt now that we know it (keeps the change date).
            if ($user->needsRehash()) {
                $changed = $user->last_password_changed_date;
                $user->setPassword($this->password);
                $user->last_password_changed_date = $changed;
                $user->save(false, ['password', 'last_password_changed_date']);
            }
            return Yii::$app->user->login($user, 0);
        }

        return false;
    }

    /**
     * Finds user by [[username]]
     *
     * @return User|null
     */
    protected function getUser()
    {
        if ($this->_user === null) {
            $this->_user = User::findByUsername($this->username);
        }

        return $this->_user;
    }
}
