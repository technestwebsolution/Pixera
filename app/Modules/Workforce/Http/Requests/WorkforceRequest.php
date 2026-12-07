<?php

declare(strict_types=1);

namespace App\Modules\Workforce\Http\Requests;

use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationRequest;

final class WorkforceRequest extends AdministrationRequest
{
    public function rules(): array
    {
        $date = ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2199-12-31'];
        $revision = ['required', 'integer', 'min:1'];
        $page = ['sometimes', 'integer', 'min:1', 'max:10000'];

        return match ($this->route('operation')) {
            'schedule', 'day' => ['date' => ['sometimes', ...array_slice($date, 1)], 'page' => $page],
            'month' => ['month' => ['required', 'date_format:Y-m', 'regex:/^(19|20|21)[0-9]{2}-/'], 'page' => $page],
            'in', 'out' => ['session' => ['required', 'uuid']],
            'leave' => ['page' => $page, 'type_page' => $page],
            'ask' => ['from_date' => $date, 'to_date' => [...$date, 'after_or_equal:from_date'],
                'leave_type_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:1000']],
            'decide' => ['status' => ['required', 'in:approved,rejected,cancelled'], 'expected_revision' => $revision],
            'holidays' => ['page' => $page],
            'addHoliday' => ['date' => $date, 'name' => ['required', 'string', 'max:120']],
            'editHoliday' => ['date' => $date, 'name' => ['required', 'string', 'max:120'], 'expected_revision' => $revision],
            'archiveHoliday' => ['expected_revision' => $revision],
            default => [],
        };
    }
}
