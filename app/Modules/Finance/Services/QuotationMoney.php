<?php

namespace App\Modules\Finance\Services;

final class QuotationMoney
{
    public static function format(int $n, string $currency): string
    {
        $scale = $currency === 'JPY' ? 1 : 100;
        $whole = (string) intdiv($n, $scale);
        $fraction = $scale === 100 ? '.'.str_pad((string) ($n % 100), 2, '0', STR_PAD_LEFT) : '';
        if ($currency === 'INR' && strlen($whole) > 3) {
            $tail = substr($whole, -3);
            $head = substr($whole, 0, -3);
            $whole = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $head).','.$tail;
        } else {
            $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);
        }

        return ($currency === 'INR' ? '₹' : $currency.' ').$whole.$fraction;
    }
}
