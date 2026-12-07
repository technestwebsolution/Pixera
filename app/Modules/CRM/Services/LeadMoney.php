<?php

declare(strict_types=1);

namespace App\Modules\CRM\Services;

use Illuminate\Validation\ValidationException;

final class LeadMoney
{
    public static function minor(?string $amount, ?string $currency): ?int
    {
        if ($amount === null || $amount === '') {
            return null;
        }
        $digits = $currency === 'JPY' ? 0 : 2;
        if ($currency === null || ! preg_match($digits === 0 ? '/\A[0-9]{1,9}\z/' : '/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/', $amount) || ($digits === 0 && str_contains($amount, '.'))) {
            throw ValidationException::withMessages(['estimated_value' => 'Enter a nonnegative amount with the selected currency precision.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $amount), 2, '');

        return (int) $whole * (10 ** $digits) + (int) str_pad($fraction, $digits, '0');
    }

    public static function decimal(int|string|null $minor, ?string $currency): ?string
    {
        if ($minor === null) {
            return null;
        }
        if ($currency === 'JPY') {
            return (string) $minor;
        }
        $value = str_pad((string) $minor, 3, '0', STR_PAD_LEFT);

        return substr($value, 0, -2).'.'.substr($value, -2);
    }
}
