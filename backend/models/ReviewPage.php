<?php

namespace backend\models;

use backend\components\Reviews;
use Yii;
use yii\db\ActiveRecord;

/**
 * A public review page (ReviewHub "client"): branding, services, topics, Google link.
 *
 * @property int         $id
 * @property string      $name
 * @property string      $slug
 * @property string|null $tagline
 * @property string|null $logo_path
 * @property string      $color_primary
 * @property string      $color_accent
 * @property string|null $google_url
 * @property string|null $services
 * @property string|null $topics
 * @property string|null $alert_email
 * @property int         $google_for_all
 * @property int         $active
 * @property int         $status
 * @property string      $created_at
 * @property int|null    $created_by
 * @property string|null $updated_at
 * @property int|null    $updated_by
 */
class ReviewPage extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'review_page';
    }

    public function rules(): array
    {
        return [
            [['name', 'slug', 'tagline', 'google_url', 'alert_email', 'services', 'topics'], 'trim'],
            [['name', 'slug'], 'required'],
            [['name'], 'string', 'max' => 150],
            [['slug'], 'filter', 'filter' => fn($v) => is_array($v) ? $v : trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower((string) $v)), '-')],
            [['slug'], 'match', 'pattern' => '/^[a-z0-9][a-z0-9-]{1,79}$/', 'message' => 'Link name: letters, numbers and dashes (2–80).'],
            [['slug'], 'unique', 'filter' => ['status' => 1], 'message' => 'That link name is already used by another review page.'],
            [['tagline'], 'string', 'max' => 200],
            [['google_url'], 'string', 'max' => 500],
            [['google_url'], 'validateGoogle'],
            [['alert_email'], 'email', 'message' => 'Enter a valid alert email, or leave it empty.'],
            [['color_primary', 'color_accent'], 'match', 'pattern' => '/^#[0-9a-fA-F]{6}$/', 'message' => 'Pick a colour.'],
            [['services', 'topics'], 'filter', 'filter' => fn($v) => implode("\n", array_slice(Reviews::lines($v), 0, 20)) ?: null],
            [['google_for_all', 'active'], 'boolean'],
            [['google_url', 'alert_email', 'tagline'], 'default', 'value' => null],
        ];
    }

    public function validateGoogle(string $attr): void
    {
        if ($this->$attr !== null && $this->$attr !== '' && Reviews::httpsUrl($this->$attr) === null) {
            $this->addError($attr, 'The Google review link must start with https://');
        }
    }

    public function attributeLabels(): array
    {
        return [
            'name' => 'Business name', 'slug' => 'Link name', 'tagline' => 'Tagline', 'logo_path' => 'Logo',
            'color_primary' => 'Main colour', 'color_accent' => 'Button colour', 'google_url' => 'Google review link',
            'services' => 'Services', 'topics' => 'Topics for happy customers', 'alert_email' => 'Email for complaint alerts',
            'google_for_all' => 'Also show a small "Post on Google" link to 1–3 star customers', 'active' => 'Active',
        ];
    }

    public function beforeSave($insert): bool
    {
        $now = date('Y-m-d H:i:s');
        if ($insert) {
            $this->created_at = $now;
            $this->created_by = Yii::$app->has('user', true) && !Yii::$app->user->isGuest ? Yii::$app->user->id : null;
            $this->status = $this->status ?? 1;
        } else {
            $this->updated_at = $now;
            $this->updated_by = Yii::$app->has('user', true) && !Yii::$app->user->isGuest ? Yii::$app->user->id : null;
        }
        return parent::beforeSave($insert);
    }

    /** Active, not deleted pages, by name. */
    public static function options(bool $activeOnly = false): array
    {
        $q = static::find()->where(['status' => 1])->orderBy(['name' => SORT_ASC]);
        if ($activeOnly) {
            $q->andWhere(['active' => 1]);
        }
        return $q->select(['name', 'id'])->indexBy('id')->column();
    }

    /** The page used when only one is needed (first active one). */
    public static function defaultPage(): ?self
    {
        return static::find()->where(['status' => 1, 'active' => 1])->orderBy(['id' => SORT_ASC])->one();
    }

    public function getSubmissions(): \yii\db\ActiveQuery
    {
        return $this->hasMany(ReviewSubmission::class, ['review_page_id' => 'id']);
    }
}
