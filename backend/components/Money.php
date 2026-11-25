<?php

namespace backend\components;

/**
 * Rupee amounts the Indian way: ₹1,73,368.00 (lakh / crore grouping), so lists,
 * totals and tiles read the same everywhere. Works without the intl extension.
 */
class Money
{
    public static function inr($value, int $decimals = 2, bool $symbol = true): string
    {
        $v    = round((float)$value, $decimals);
        $sign = $v < 0 ? '-' : '';
        [$int, $frac] = array_pad(explode('.', number_format(abs($v), $decimals, '.', '')), 2, '');

        // Last three digits, then groups of two: 1,73,368
        if (strlen($int) > 3) {
            $head = substr($int, 0, -3);
            $int  = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $head) . ',' . substr($int, -3);
        }
        return $sign . ($symbol ? '₹' : '') . $int . ($decimals > 0 ? '.' . $frac : '');
    }
}
