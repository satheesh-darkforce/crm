<?php

namespace yii\helpers;

/**
 * Replaces Yii's empty yii\helpers\Html (loaded through Yii::$classMap in
 * backend/config/bootstrap.php), so every Html / bootstrap5\Html call uses it.
 *
 * A text box or textarea can only show text. When a form is shown again after a
 * failed save and the posted value of a field was a list (name[]=x — never sent by
 * the real form), the input is shown empty instead of failing with "Array to string
 * conversion"; the field's own validator reports the error. Lists stay lists for the
 * inputs that take them (checkbox lists, multi-selects).
 */
class Html extends BaseHtml
{
    public static function activeInput($type, $model, $attribute, $options = [])
    {
        if (!array_key_exists('value', $options) && is_array(static::getAttributeValue($model, $attribute))) {
            $options['value'] = '';
        }
        return parent::activeInput($type, $model, $attribute, $options);
    }

    public static function activeTextarea($model, $attribute, $options = [])
    {
        if (!isset($options['value']) && is_array(static::getAttributeValue($model, $attribute))) {
            $options['value'] = '';
        }
        return parent::activeTextarea($model, $attribute, $options);
    }
}
