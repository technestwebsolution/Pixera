<?php

namespace App\Modules\Finance\Http\Requests;

use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationRequest;
use App\Modules\IdentityAndOrganizations\Services\AgencyPreferences;
use Illuminate\Validation\Rule;

final class PaymentRequest extends AdministrationRequest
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
        $amount = ['required', 'string', 'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/'];
        $posting = ['amount' => $amount, 'payment_date' => ['required', 'date_format:Y-m-d'], 'method' => ['required', 'in:cash,upi,bank_transfer,card,cheque,other'], 'transaction_reference' => ['nullable', 'string', 'max:191'], 'notes' => ['nullable', 'string', 'max:5000'], 'generate_receipt' => ['sometimes', 'boolean'], 'allocations' => ['sometimes', 'array', 'max:100'], 'allocations.*' => ['array:milestone_id,amount'], 'allocations.*.milestone_id' => ['required', 'uuid'], 'allocations.*.amount' => $amount];
        $replacement = [];
        foreach ($posting as $key => $rules) {
            $replacement['replacement.'.$key] = array_map(fn ($rule) => $rule === 'required' ? 'required_with:replacement' : $rule, $rules);
        }

        return match ($this->route('operation')) {
            'post' => $posting + ['request_key' => ['required', 'uuid'], 'event_id' => ['required', 'uuid'], 'client_id' => ['required', 'uuid']],
            'adjust' => ['request_key' => ['required', 'uuid'], 'kind' => ['required', 'in:refund,reversal,correction'], 'amount' => ['required_if:kind,refund', 'nullable', 'string', 'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/'], 'payment_date' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'min:5', 'max:500'], 'transaction_reference' => ['nullable', 'string', 'max:191'], 'notes' => ['nullable', 'string', 'max:5000'], 'replacement' => ['required_if:kind,correction', 'array:amount,payment_date,method,transaction_reference,notes,generate_receipt,allocations'], ...$replacement],
            'proof' => ['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.config('payments.max_upload_kb')]],
            'receipt' => [],
            default => ['section' => ['sometimes', 'in:overview,all,pending,overdue,receipts'], 'page' => ['sometimes', 'integer', 'between:1,10000'], 'search' => ['sometimes', 'nullable', 'string', 'max:160'], 'client_id' => ['sometimes', 'nullable', 'uuid'], 'event_id' => ['sometimes', 'nullable', 'uuid'], 'currency' => ['sometimes', 'nullable', Rule::in(AgencyPreferences::CURRENCIES)], 'method' => ['sometimes', 'nullable', 'in:cash,upi,bank_transfer,card,cheque,other'], 'kind' => ['sometimes', 'nullable', 'in:collection,refund,reversal'], 'status' => ['sometimes', 'nullable', 'in:unpaid,partially_paid,fully_paid'], 'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')], 'cutoff' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'period' => ['sometimes', 'in:Weekly,Monthly,Yearly']],
        };
    }
}
