<?php

namespace App\Modules\Finance\Services;

use Illuminate\Validation\ValidationException;

final class QuotationCalculator
{
    private const MAX = 99999999999;

    public function decimal(string $value, int $digits, string $field, int $whole = 9): int
    {
        if (! preg_match('/\A[0-9]{1,'.$whole.'}'.($digits ? '(?:\.[0-9]{1,'.$digits.'})?' : '').'\z/', $value)) {
            throw ValidationException::withMessages([$field => 'Enter a nonnegative decimal with supported precision.']);
        }
        [$a,$b] = array_pad(explode('.', $value), 2, '');

        return (int) $a * (10 ** $digits) + (int) str_pad($b, $digits, '0');
    }

    private function round(int $numerator, int $denominator): int
    {
        return intdiv($numerator + intdiv($denominator, 2), $denominator);
    }

    public function calculate(array $d, bool $issue = false): array
    {
        $digits = ($d['currency'] ?? 'INR') === 'JPY' ? 0 : 2;
        $lines = [];
        $subtotal = 0;
        foreach ($d['services'] ?? [] as $i => $row) {
            $quantity = $this->decimal($row['quantity'] ?? '1', 3, 'services.'.$i.'.quantity', 3);
            $rate = $this->decimal($row['rate'] ?? '0', $digits, 'services.'.$i.'.rate');
            $amount = $this->round($quantity * $rate, 1000);
            $lines[] = $amount;
            $subtotal += $amount;
            abort_if($subtotal > self::MAX, 422, 'Quotation amount exceeds the supported bound.');
        }
        if (($d['pricing_mode'] ?? 'package') === 'package') {
            $subtotal = $this->decimal($d['package_price'] ?? '0', $digits, 'package_price');
        }
        $discount = ($d['discount_mode'] ?? 'fixed') === 'percent' ? $this->round($subtotal * $this->percent($d['discount'] ?? '0', 'discount'), 10000) : $this->decimal($d['discount'] ?? '0', $digits, 'discount');
        if ($discount > $subtotal) {
            throw ValidationException::withMessages(['discount' => 'Discount cannot exceed subtotal.']);
        }
        $discounted = $subtotal - $discount;
        $rate = $this->percent($d['tax_rate'] ?? '0', 'tax_rate');
        $inclusive = ($d['tax_mode'] ?? 'exclusive') === 'inclusive';
        $tax = $this->round($discounted * $rate, $inclusive ? 10000 + $rate : 10000);
        $total = $inclusive ? $discounted : $discounted + $tax;
        abort_if($total > self::MAX, 422, 'Quotation amount exceeds the supported bound.');
        $schedule = $this->schedule($d['payments'] ?? [], $d['payment_mode'] ?? 'percent', $total, $digits, $issue);

        return ['subtotal_minor' => $subtotal, 'discount_minor' => $discount, 'net_minor' => $inclusive ? $discounted - $tax : $discounted, 'tax_minor' => $tax, 'total_minor' => $total, 'line_amounts' => $lines, 'instalments' => $schedule['amounts'], 'schedule_valid' => $schedule['valid'], 'amount_words' => $this->words($total, $digits, $d['currency'] ?? 'INR')];
    }

    private function percent(string $value, string $field): int
    {
        $n = $this->decimal($value, 2, $field, 3);
        if ($n > 10000) {
            throw ValidationException::withMessages([$field => 'Percentage cannot exceed 100.']);
        }

        return $n;
    }

    private function schedule(array $rows, string $mode, int $total, int $digits, bool $issue): array
    {
        $values = [];
        $sum = 0;
        foreach ($rows as $i => $row) {
            $n = $mode === 'percent' ? $this->percent($row['value'] ?? '0', 'payments.'.$i.'.value') : $this->decimal($row['value'] ?? '0', $digits, 'payments.'.$i.'.value');
            $sum += $n;
            $values[] = $mode === 'percent' ? $this->round($total * $n, 10000) : $n;
        }
        $valid = count($rows) > 0 && $sum === ($mode === 'percent' ? 10000 : $total);
        if ($valid && $mode === 'percent') {
            $values[count($values) - 1] += $total - array_sum($values);
            $last = count($values) - 1;
            if ($values[$last] < 0) {
                $debt = -$values[$last];
                $values[$last] = 0;
                for ($i = $last - 1; $i >= 0 && $debt > 0; $i--) {
                    $take = min($debt, $values[$i]);
                    $values[$i] -= $take;
                    $debt -= $take;
                }
            }

        }
        if ($issue && ! $valid) {
            throw ValidationException::withMessages(['payments' => 'Before issuance, instalments must total 100% or the grand total.']);
        }

        return ['amounts' => $values, 'valid' => $valid];
    }

    private function integerWords(int $n): string
    {
        $small = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
        if ($n < 20) {
            return $small[$n];
        }if ($n < 100) {
            return $tens[intdiv($n, 10)].($n % 10 ? ' '.$small[$n % 10] : '');
        }
        foreach ([10000000 => 'crore', 100000 => 'lakh', 1000 => 'thousand', 100 => 'hundred'] as $div => $word) {
            if ($n >= $div) {
                return $this->integerWords(intdiv($n, $div)).' '.$word.($n % $div ? ' '.$this->integerWords($n % $div) : '');
            }
        }

        return '';
    }

    private function words(int $minor, int $digits, string $currency): string
    {
        $scale = 10 ** $digits;

        return ucfirst($this->integerWords(intdiv($minor, $scale))).' '.($currency === 'INR' ? 'rupees' : $currency).($minor % $scale ? ' and '.$this->integerWords($minor % $scale).' '.($currency === 'INR' ? 'paise' : 'minor units') : '').' only';
    }
}
