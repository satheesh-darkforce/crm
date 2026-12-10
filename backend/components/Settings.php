<?php

namespace backend\components;

use backend\models\AppSetting;
use Yii;

/**
 * Company Settings stored in the app_setting table (Settings → Company Settings).
 *
 *   Settings::get('company.gstin')       Settings::set(['company.gstin' => '29ABC…'])
 *
 * Values are cached; secrets (keys in SECRET_KEYS, e.g. the SMTP app password) are
 * encrypted with params['settingsKey'] from common/config/params-local.php, so the
 * database never holds them in plain text. SettingsBootstrap layers these values over
 * backend/config/params.php on every request.
 */
class Settings
{
    public const SECRET_KEYS = ['smtp.password', 'wa.accessToken', 'wa.appSecret'];
    private const CACHE_KEY  = 'app-settings-v1';

    /** @var array<string,string>|null */
    private static ?array $all = null;

    /** All saved values (secrets still encrypted), key => value. */
    public static function all(): array
    {
        if (self::$all === null) {
            $cache = Yii::$app->has('cache') ? Yii::$app->cache : null;
            $rows  = $cache ? $cache->get(self::CACHE_KEY) : false;
            if (!is_array($rows)) {
                $rows = AppSetting::find()->select(['value', 'key'])->indexBy('key')->column();
                $cache?->set(self::CACHE_KEY, $rows, 3600);
            }
            self::$all = $rows;
        }
        return self::$all;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $v = self::all()[$key] ?? null;
        if ($v === null || $v === '') {
            return $default;
        }
        return in_array($key, self::SECRET_KEYS, true) ? self::decrypt($v) : $v;
    }

    /** True when a value (e.g. the app password) has been saved, without revealing it. */
    public static function has(string $key): bool
    {
        return (self::all()[$key] ?? '') !== '';
    }

    /** Save several values at once; null removes a key. */
    public static function set(array $values): void
    {
        $now = date('Y-m-d H:i:s');
        $by  = Yii::$app->has('user', true) && !Yii::$app->user->isGuest ? (int)Yii::$app->user->id : null;
        foreach ($values as $key => $value) {
            $row = AppSetting::findOne(['key' => $key]);
            if ($value === null) {
                $row?->delete();
                continue;
            }
            $value = (string)$value;
            if ($value !== '' && in_array($key, self::SECRET_KEYS, true)) {
                $value = self::encrypt($value);
            }
            $row ??= new AppSetting(['key' => $key]);
            $row->value      = $value;
            $row->updated_at = $now;
            $row->updated_by = $by;
            $row->save(false);
        }
        self::$all = null;
        if (Yii::$app->has('cache')) {
            Yii::$app->cache->delete(self::CACHE_KEY);
        }
    }

    private static function encrypt(string $plain): string
    {
        return base64_encode(Yii::$app->security->encryptByKey($plain, self::key()));
    }

    private static function decrypt(string $stored): ?string
    {
        $raw   = base64_decode($stored, true);
        $plain = $raw === false ? false : Yii::$app->security->decryptByKey($raw, self::key());
        return $plain === false ? null : $plain;
    }

    /** Server-only key (params-local.php); falls back to the cookie key so it is never empty. */
    private static function key(): string
    {
        $cookieKey = Yii::$app->request instanceof \yii\web\Request ? Yii::$app->request->cookieValidationKey : null;
        return (string)(Yii::$app->params['settingsKey'] ?? $cookieKey ?? 'maestro-settings');
    }
}
