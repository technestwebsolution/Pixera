<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Finance\Services\QuotationCalculator;
use App\Modules\Finance\Services\QuotationDefinition;
use Illuminate\Support\Facades\Validator;

/** Reuses Finance's authoritative definition validation and exact minor-unit calculation. */
final class ProjectPricing
{
    public function __construct(private QuotationCalculator $calculator) {}

    public function snapshot(array $definition): array
    {
        $data = Validator::make(['definition' => QuotationDefinition::normalize($definition)], QuotationDefinition::rules())->validate()['definition'];

        return ['definition' => $data, 'totals' => $this->calculator->calculate($data), 'currency' => $data['currency']];
    }
}
