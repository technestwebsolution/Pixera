<?php

declare(strict_types=1);

namespace App\Modules\Workforce\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\Workforce\Repositories\WorkforceRecords;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Holidays
{
    public function __construct(
        private readonly WorkforceRecords $records,
        private readonly WorkforceMutation $mutation,
    ) {}

    public function change(MemberContext $actor, ?string $id, array $input): void
    {
        $this->mutation->run($actor, 'holidays.manage', function () use ($actor, $id, $input): void {
            $query = $this->records->holidays($actor);
            if ($id === null) {
                $this->assertDateAvailable($actor, $input['date'], null);
                $newId = (string) Str::uuid();
                DB::table('workforce_holidays')->insert($input + ['id' => $newId, 'agency_id' => $actor->agencyReference]);
                $this->mutation->audit($actor, 'holiday_added', 'holiday', $newId);

                return;
            }
            $record = (clone $query)->where('id', $id)->first();
            if ($record === null) {
                abort(404);
            }
            abort_unless((int) $record->revision === (int) $input['expected_revision'], 409);
            $changes = ['revision' => $record->revision + 1];
            if (isset($input['date'])) {
                $this->assertDateAvailable($actor, $input['date'], $id);
                $changes += ['date' => $input['date'], 'name' => $input['name']];
            } else {
                $changes['archived_at'] = now('UTC');
            }
            $query->where('id', $id)->update($changes);
            $this->mutation->audit($actor, isset($input['date']) ? 'holiday_updated' : 'holiday_archived', 'holiday', $id);
        });
    }

    private function assertDateAvailable(MemberContext $actor, string $date, ?string $id): void
    {
        if ($this->records->holidays($actor)->where('date', $date)->when($id, fn ($query) => $query->where('id', '<>', $id))->exists()) {
            throw ValidationException::withMessages(['date' => 'A studio holiday already exists on this date.']);
        }
    }
}
