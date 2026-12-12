<?php

namespace App\Modules\Bookings\Http\Requests;

use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationRequest;
use Illuminate\Validation\Rule;

final class ProjectRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return $this->isMethod('post') ? self::creationRules() : [
            'client_id' => ['sometimes', 'uuid'], 'lead_id' => ['sometimes', 'uuid'], 'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d'], 'sort' => ['sometimes', 'in:newest,name'],
            'search' => ['nullable', 'string', 'max:160'],
            'event_type' => ['sometimes', 'string', 'max:150'],
            'status' => ['sometimes', Rule::in(['all', 'draft', 'confirmed', 'in_progress', 'post_production', 'completed', 'cancelled'])],
            'page' => ['sometimes', 'integer', 'between:1,10000'],
        ];
    }

    public static function creationRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'client_id' => ['nullable', 'uuid'],
            'lead_id' => ['nullable', 'uuid'],
            'event_type' => ['nullable', 'string', 'max:150'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
            'pricing' => ['sometimes', 'array'],
            'shoots' => ['sometimes', 'array', 'max:50'],
            'shoots.*' => ['array'],
            'deliverables' => ['sometimes', 'array', 'max:50'],
            'deliverables.*' => ['array'],
            'location' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:5000'],
            'request_key' => ['required', 'uuid'],
        ];
    }
}
