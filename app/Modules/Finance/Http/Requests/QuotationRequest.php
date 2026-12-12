<?php

namespace App\Modules\Finance\Http\Requests;

use App\Modules\Finance\Services\QuotationDefinition;
use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationRequest;
use Illuminate\Validation\Rule;

final class QuotationRequest extends AdministrationRequest
{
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
