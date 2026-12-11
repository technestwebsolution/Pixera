<?php

namespace App\Modules\Workforce\Http\Requests;

use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationRequest;
use App\Modules\Workforce\Services\TaskWorkflow;
use Illuminate\Validation\Rule;

final class TaskRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return match ($this->route('operation')) {
            'create' => ['request_key' => ['required', 'uuid'], 'title' => ['required', 'string', 'max:200'], 'description' => ['required', 'string', 'max:10000'], 'priority' => ['required', Rule::in(TaskWorkflow::PRIORITIES)], 'deadline' => ['required', 'date_format:Y-m-d'], 'assigned_membership_id' => ['required', 'uuid'], 'event_id' => ['nullable', 'uuid']],
            'transition' => ['expected_revision' => ['required', 'integer', 'min:1'], 'action' => ['required', 'in:start,submit,approve,request_revision'], 'reason' => ['required_if:action,request_revision', 'nullable', 'string', 'min:5', 'max:5000']],
            'upload' => ['expected_revision' => ['required', 'integer', 'min:1'], 'file' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:'.config('tasks.max_upload_kb')]],
            default => ['document_page' => ['sometimes', 'integer', 'between:1,10000'], 'search' => ['nullable', 'string', 'max:160'], 'page' => ['sometimes', 'integer', 'between:1,10000']],
        };
    }
}
