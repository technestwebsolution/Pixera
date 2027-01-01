<?php

namespace App\Modules\Finance\Http\Requests;

use App\Modules\Finance\Services\QuotationDefinition;
use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationRequest;
use Illuminate\Validation\Rule;

final class QuotationRequest extends AdministrationRequest
{
    protected function prepareForValidation(): void
    {
        if (is_array($this->input('definition'))) {
            $this->merge(['definition' => QuotationDefinition::normalize($this->input('definition'))]);
        }
    }

    public function messages(): array
    {
        return [
            'definition.title.required' => 'Enter a quotation title.',
            'definition.issue_date.required' => 'Choose an issue date.',
            'definition.valid_until.after_or_equal' => 'Choose an issue date on or before the original validity date.',
            'definition.services.*.title.required' => 'Enter a title for service :position.',
            'definition.terms.*.required' => 'Enter text for term :position or remove the row.',
            'definition.services.*.rate.required_if' => 'Enter a rate for service :position when pricing each line.',
            'definition.services.*.quantity.required_if' => 'Enter a quantity for service :position when pricing each line.',
            'definition.services.*.quantity.regex' => 'Enter a quantity up to 999.999 with at most three decimal places.',
            'definition.services.*.rate.regex' => 'Enter a nonnegative service rate with up to two decimal places.',
            'definition.deliverables.*.heading.required_with' => 'Add a heading for deliverable :position or clear the entire row.',
            'definition.package_price.regex' => 'Enter a package price with up to nine digits and two decimal places.',
            'definition.discount.regex' => 'Enter a nonnegative discount with up to two decimal places.',
            'definition.tax_rate.regex' => 'Enter a percentage from 0 to 100 with up to two decimal places.',
        ];
    }

    public function rules(): array
    {
        $revision = ['expected_revision' => ['required', 'integer', 'min:1']];
        $refs = ['client_id' => ['nullable', 'uuid'], 'lead_id' => ['nullable', 'uuid']];

        return match ($this->route('operation')) {
            'create' => QuotationDefinition::rules() + $refs + ['request_key' => ['required', 'uuid']],
            'update' => QuotationDefinition::rules() + $refs + $revision,
            'calculate' => QuotationDefinition::rules(),
            'transition' => $revision + ['action' => ['required', Rule::in(['send', 'accept', 'decline', 'cancel', 'revise', 'archive', 'restore', 'link-client'])], 'issued_version' => ['sometimes', 'integer', 'min:1'], 'update_lead' => ['sometimes', 'boolean']],
            'duplicate' => $revision + ['request_key' => ['required', 'uuid']],
            'template-create','template-update' => QuotationDefinition::rules() + ['name' => ['required', 'string', 'max:120'], 'kind' => ['required', Rule::in(['native', 'pdf'])], 'privacy_reviewed' => ['required', 'accepted'], 'expected_revision' => ['sometimes', 'integer', 'min:1']],
            'template-action' => $revision + ['action' => ['required', Rule::in(['archive', 'restore', 'default', 'duplicate'])]],
            'review' => ['expected_revision' => ['required', 'integer', 'min:0'], 'review_values' => ['present', 'array:title,currency,client_name,phone,email,event_name,event_date,issue_date,valid_until,package_price,discount,tax_rate,subtotal,total,services,crew,quantity,rate,deliverables,payments,terms,about'], 'review_values.*' => ['nullable', 'string', 'max:6000']],
            'upload' => ['file' => ['required', 'file', 'mimes:pdf', 'max:'.config('quotations.max_upload_kb')]],
            default => ['category' => ['sometimes', Rule::in(['crew_roles', 'deliverable_types'])], 'search' => ['sometimes', 'nullable', 'string', 'max:160'], 'status' => ['sometimes', Rule::in(['all', 'draft', 'sent', 'accepted', 'declined', 'expired', 'cancelled'])], 'client_id' => ['sometimes', 'uuid'], 'lead_id' => ['sometimes', 'uuid'], 'date_from' => ['sometimes', 'date_format:Y-m-d'], 'date_to' => ['sometimes', 'date_format:Y-m-d'], 'sort' => ['sometimes', Rule::in(['newest', 'oldest', 'number'])], 'page' => ['sometimes', 'integer', 'between:1,10000'], 'archived' => ['sometimes', 'boolean'], 'version' => ['sometimes', 'integer', 'min:1']],
        };
    }
}
