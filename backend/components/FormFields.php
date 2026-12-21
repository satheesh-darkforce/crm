<?php

namespace backend\components;

use yii\base\Model;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\web\View;

/**
 * Form field management (Settings → Company Settings → Form fields).
 *
 * For each managed form the admin picks, per field: Shown, Shown + required, or
 * Hidden. Stored in app_setting as  form.<form>.<attribute> = show | required | hidden.
 * Nothing saved = the field's default, which matches how the form worked before.
 *
 *  - Models pass their rules through FormFields::rules(), which removes the
 *    built-in "required" for managed fields and adds it back for the ones set to
 *    required. A hidden field is never required.
 *  - Forms call FormFields::register(), which hides the hidden fields' columns.
 *    Hidden inputs stay in the page (still posted), so editing a record keeps the
 *    value it already has.
 *
 * Fields that the app depends on (names, GST type, units…) are not listed here,
 * so they cannot be hidden or made optional.
 */
class FormFields
{
    public const SHOW     = 'show';
    public const REQUIRED = 'required';
    public const HIDDEN   = 'hidden';

    /**
     * Managed forms. Per field:
     *  label       shown in settings
     *  req         default: required (true) or optional (false)
     *  canRequire  false = can only be shown / hidden
     *  newOnly     required only when adding (not when editing)
     *  replace     also drop this field's conditional "required" rules (they are
     *              replaced by this setting)
     *  also        other attributes hidden together with this one
     *  blank       value saved when empty (columns that do not allow NULL);
     *              a string attribute name = copy that attribute
     */
    public static function forms(): array
    {
        $simple = Crm::simple();
        $forms = [
            'employee' => [
                'title'  => 'Add / edit employee',
                'icon'   => 'fas fa-user-plus',
                'locked' => ['Employee name', 'Login account (username, password, role)'],
                'fields' => [
                    'dob'                => ['label' => 'Date of birth'],
                    'doj'                => ['label' => 'Date of join'],
                    'branch'             => ['label' => 'Branch', 'req' => true],
                    'mobile'             => ['label' => 'Mobile', 'req' => true],
                    'official_mobile_no' => ['label' => 'Alt phone number'],
                    'email_id'           => ['label' => 'Email'],
                    'official_email_id'  => ['label' => 'Official email'],
                    'qualification'      => ['label' => 'Qualification'],
                    'employment_type'    => ['label' => 'Employment type'],
                    'department'         => ['label' => 'Department', 'req' => true],
                    'designation'        => ['label' => 'Designation', 'req' => true],
                    'team'               => ['label' => 'Team', 'req' => true],
                    'hiring_mode'        => ['label' => 'Hiring mode'],
                    'account_number'     => ['label' => 'Bank account number'],
                    'ifsc_code'          => ['label' => 'IFSC code'],
                    'bank'               => ['label' => 'Bank name'],
                    'bank_branch'        => ['label' => 'Bank branch'],
                    'esi_details'        => ['label' => 'ESI number'],
                    'pf_details'         => ['label' => 'PF number'],
                    'uan_details'        => ['label' => 'UAN number'],
                    'pan'                => ['label' => 'PAN number'],
                    'profile_photo'      => ['label' => 'Profile photo', 'canRequire' => false],
                    'address'            => ['label' => 'Address', 'req' => true],
                ],
            ],
            'lead' => [
                'title'  => 'Add / edit lead',
                'icon'   => 'fas fa-bullseye',
                'locked' => ['Client name', 'Sales person'],
                'fields' => [
                    'company_name'          => ['label' => 'Company name'],
                    'email'                 => ['label' => 'Email'],
                    'contact_no'            => ['label' => 'Contact number', 'req' => $simple, 'newOnly' => true, 'replace' => true],
                    'contact_no2'           => ['label' => 'Alternate number'],
                    'address'               => ['label' => 'Address'],
                    'lead_source'           => ['label' => 'Lead source', 'req' => true, 'newOnly' => true, 'replace' => true],
                    'source_detail'         => ['label' => 'Source detail (referred by / campaign)', 'canRequire' => false],
                    'interestIds'           => ['label' => 'Interested products'],
                    'site_area'             => ['label' => 'Site area', 'also' => ['area_unit']],
                    'expected_install_date' => ['label' => 'Expected install date'],
                    'priority'              => ['label' => 'Priority', 'canRequire' => false],
                    'country'               => ['label' => 'City'],
                    'description'           => ['label' => 'Requirement / description'],
                    'title'                 => ['label' => 'Project title'],
                    'subject'               => ['label' => 'Subject', 'canRequire' => $simple],
                    'lead_value'            => ['label' => 'Lead value'],
                    'expected_budget'       => ['label' => 'Expected budget'],
                    'site_visit_by'         => ['label' => 'Site visit by'],
                    'visit_date'            => ['label' => 'Site visit date'],
                    'visit_time'            => ['label' => 'Site visit time'],
                    'quotation_by'          => ['label' => 'Quotation by'],
                    'nextfollowup_date'     => ['label' => 'Next follow-up date (when adding)', 'newOnly' => true],
                    'nextfollowup_time'     => ['label' => 'Next follow-up time (when adding)', 'newOnly' => true],
                ],
            ],
            'client' => [
                'title'  => 'Add / edit billing account',
                'icon'   => 'fas fa-address-card',
                'locked' => ['Client name', 'Client type', 'GST registration type', 'GST number', 'Tax exemption'],
                'fields' => [
                    'company_name'   => ['label' => 'Company name', 'req' => true, 'blank' => 'client_name'],
                    'contact_person' => ['label' => 'Contact person', 'req' => true, 'blank' => 'client_name'],
                    'email_id'       => ['label' => 'Email', 'req' => true, 'blank' => ''],
                    'phone'          => ['label' => 'Phone', 'req' => true, 'blank' => ''],
                    'alt_phone'      => ['label' => 'Alternate phone', 'blank' => ''],
                    'address'        => ['label' => 'Address', 'req' => true, 'blank' => ''],
                ],
            ],
            'product' => [
                'title'  => 'Add / edit product',
                'icon'   => 'fas fa-box',
                'locked' => ['Product name', 'Type (goods / service)', 'Unit', 'GST rate'],
                'fields' => [
                    'product_code'      => ['label' => 'Product code (auto when empty)', 'canRequire' => false],
                    'category_id'       => ['label' => 'Category', 'req' => true],
                    'hsn_code'          => ['label' => 'HSN / SAC code'],
                    'short_description' => ['label' => 'Short description'],
                    'description'       => ['label' => 'Description'],
                    'sale_price'        => ['label' => 'Unit price'],
                    'mrp'               => ['label' => 'MRP / list price'],
                    'price_on_request'  => ['label' => 'Price on request', 'canRequire' => false],
                    'openingStock'      => ['label' => 'Opening stock (when adding)', 'newOnly' => true],
                    'min_stock'         => ['label' => 'Minimum stock (alert level)'],
                ],
            ],
        ];
        return $forms;
    }

    public static function form(string $form): ?array
    {
        return self::forms()[$form] ?? null;
    }

    /** Settings key for a field. */
    public static function key(string $form, string $attr): string
    {
        return 'form.' . $form . '.' . $attr;
    }

    public static function defaultMode(array $field): string
    {
        return !empty($field['req']) && ($field['canRequire'] ?? true) ? self::REQUIRED : self::SHOW;
    }

    /** show | required | hidden for one field (default when nothing is saved). */
    public static function mode(string $form, string $attr): string
    {
        $field = self::form($form)['fields'][$attr] ?? null;
        if ($field === null) {
            return self::SHOW;
        }
        $mode = Settings::get(self::key($form, $attr));
        if ($mode === self::REQUIRED && !($field['canRequire'] ?? true)) {
            $mode = self::SHOW;
        }
        return in_array($mode, [self::SHOW, self::REQUIRED, self::HIDDEN], true) ? $mode : self::defaultMode($field);
    }

    public static function visible(string $form, string $attr): bool
    {
        return self::mode($form, $attr) !== self::HIDDEN;
    }

    /** Attributes (incl. companions) hidden on this form. */
    public static function hiddenAttributes(string $form): array
    {
        $out = [];
        foreach (self::form($form)['fields'] ?? [] as $attr => $f) {
            if (self::mode($form, $attr) === self::HIDDEN) {
                array_push($out, $attr, ...($f['also'] ?? []));
            }
        }
        return $out;
    }

    /**
     * Applies the settings to a model's rules.
     *
     * Unconditional "required" rules lose the managed fields; conditional ones
     * (with "when") keep them unless the field is hidden or marked "replace".
     * Then one "required" rule is added for the fields set to required — only
     * while the record's own form is in use (inForm()); elsewhere they are optional.
     */
    public static function rules(string $form, Model $model, array $rules): array
    {
        $cfg = self::form($form);
        if ($cfg === null) {
            return $rules;
        }
        $isNew   = $model instanceof \yii\db\BaseActiveRecord ? $model->getIsNewRecord() : true;
        $hidden  = array_flip(self::hiddenAttributes($form));
        $managed = $replace = $required = [];
        foreach ($cfg['fields'] as $attr => $f) {
            if (!($f['canRequire'] ?? true)) {
                continue;
            }
            $managed[$attr] = true;
            if (!empty($f['replace'])) {
                $replace[$attr] = true;
            }
            if (self::mode($form, $attr) === self::REQUIRED && (empty($f['newOnly']) || $isNew)) {
                $required[] = $attr;
            }
        }

        foreach ($rules as $i => $rule) {
            if (!is_array($rule) || ($rule[1] ?? null) !== 'required') {
                continue;
            }
            $conditional = isset($rule['when']) || isset($rule['on']);
            $keep = array_values(array_filter((array)$rule[0], function ($a) use ($hidden, $managed, $replace, $conditional) {
                if (isset($hidden[$a])) {
                    return false;
                }
                return !isset($managed[$a]) || ($conditional && !isset($replace[$a]));
            }));
            if ($keep) {
                $rules[$i][0] = $keep;
            } else {
                unset($rules[$i]);
            }
        }
        // Only when the record's own form is shown or submitted: other actions that save it
        // (status changes, follow-ups, imports) must not fail on a field they never ask for.
        if ($required && self::inForm($model)) {
            $rules[] = [$required, 'required'];
        }

        // Columns that do not allow NULL: store '' (or a copy of another field).
        foreach ($cfg['fields'] as $attr => $f) {
            if (!array_key_exists('blank', $f)) {
                continue;
            }
            $blank = $f['blank'];
            $rules[] = [[$attr], 'default', 'value' => $blank === ''
                ? ''
                : fn($m) => (string)$m->$blank];
        }
        return array_values($rules);
    }

    /** True while the model's form is being shown (GET) or submitted (POST with its fields). */
    private static function inForm(Model $model): bool
    {
        $app = \Yii::$app;
        if (!$app instanceof \yii\web\Application) {
            return false;
        }
        $req = $app->getRequest();
        if (!$req->getIsPost()) {
            return true;
        }
        $data = $req->post($model->formName());
        return is_array($data) && $data !== [];
    }

    /**
     * Hides this form's hidden fields (their grid column) and, when $stars is
     * true, marks required fields with * (forms whose CSS does not already do it).
     */
    public static function register(View $view, string $form, Model $model, string $formId, bool $stars = false): void
    {
        $ids = array_map(fn($a) => Html::getInputId($model, $a), self::hiddenAttributes($form));
        if ($stars) {
            $view->registerCss("#$formId .required > label::after, #$formId .required > .form-label::after { content: ' *'; color: var(--app-danger, #dc3545); font-weight: 700; }");
        }
        if (!$ids) {
            return;
        }
        $view->registerCss('.ff-hidden{display:none!important}');
        $view->registerJs('(function (ids) {
    var form = document.getElementById(' . Json::encode($formId) . ');
    if (!form) { return; }
    ids.forEach(function (id) {
        var el = document.getElementById(id);
        if (!el || !form.contains(el)) { return; }
        var box = el.closest(".field-" + id) || el;
        var col = box.closest("[class*=\"col-\"]");
        (col && form.contains(col) ? col : box).classList.add("ff-hidden");
    });
})(' . Json::encode(array_values($ids)) . ');', View::POS_END);
    }
}
