<?php

namespace Modules\Apartment\Services\Gasn;

final class GasnValue
{
    /** "\r\nXOLMATOV ... " kabi qiymatlarni tozalaydi; bo'sh satr -> null */
    public static function clean(mixed $value): ?string
    {
        if ($value === null) return null;
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }

    /**
     * $current (DB qatori) dan farq qiladigan $new maydonlarini qaytaradi.
     */
    public static function diff(array $current, array $new): array
    {
        $diff = [];
        foreach ($new as $col => $value) {
            if ((string) ($current[$col] ?? '') !== (string) ($value ?? '') || (($current[$col] ?? null) === null) !== ($value === null)) {
                $diff[$col] = $value;
            }
        }

        return $diff;
    }
}
