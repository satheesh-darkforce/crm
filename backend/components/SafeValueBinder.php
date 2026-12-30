<?php

namespace backend\components;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * SECURITY: spreadsheet exports never turn typed text into a live formula.
 *
 * PhpSpreadsheet stores any text that starts with "=" as a formula, so a client or lead
 * named "=HYPERLINK(…)" (or worse) would run when the exported file is opened in Excel.
 * The CRM writes no formulas of its own, so every such value is kept as plain text.
 * Registered for the whole app in backend/config/bootstrap.php.
 */
class SafeValueBinder extends DefaultValueBinder
{
    public static function dataTypeForValue(mixed $value): string
    {
        $type = parent::dataTypeForValue($value);
        return $type === DataType::TYPE_FORMULA ? DataType::TYPE_STRING : $type;
    }
}
