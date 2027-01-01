<?php

namespace App\Modules\Finance\Http\Requests;

use App\Modules\Finance\Services\ExpensePosting;
use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationRequest;
use App\Modules\IdentityAndOrganizations\Services\AgencyPreferences;
use Illuminate\Validation\Rule;

final class CashBookRequest extends AdministrationRequest
{
    public function messages(): array
    {
        return [
            'amount.regex' => 'Enter an amount with up to nine digits and two decimal places.',
            'to.after_or_equal' => 'Choose an end date on or after the start date.',
        ];
    }

    public function rules(): array
    {
        $dates = ['expense_date' => ['required', 'date_format:Y-m-d'], 'request_key' => ['required', 'uuid'], 'notes' => ['nullable', 'string', 'max:5000']];

        return match ($this->route('operation')) {
            'post' => $dates + ['event_id' => ['nullable', 'uuid'], 'amount' => ['required', 'string', 'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/'], 'method' => ['required', 'in:cash,upi,bank_transfer,card,cheque,other'], 'category' => ['required', Rule::in(ExpensePosting::CATEGORIES)], 'payee' => ['required', 'string', 'max:200']],
            'reverse' => $dates + ['reason' => ['required', 'string', 'min:5', 'max:500']],
            'document' => ['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.config('cashbook.max_upload_kb')]],
            default => ['page' => ['sometimes', 'integer', 'between:1,10000'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')], 'currency' => ['nullable', Rule::in(AgencyPreferences::CURRENCIES)], 'method' => ['nullable', 'in:cash,upi,bank_transfer,card,cheque,other'], 'event_id' => ['nullable', 'uuid'], 'source' => ['nullable', 'in:payment,expense']],
        };
    }
}
