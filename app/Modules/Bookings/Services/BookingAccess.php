<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Repositories\Projects;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;

final class BookingAccess
{
    public function __construct(private AgencyWorkspace $workspace, private WorkforceDirectory $directory, private Projects $projects, private AgencyAudit $audit) {}

    public function authorize(MemberContext $actor, string $permission = 'projects.view'): void
    {
        abort_unless(config('bookings.enabled') && config('identity.runtime_enabled') && config('identity.administration_enabled'), 404);
        abort_unless($this->workspace->allows($actor, 'projects.view') && $this->workspace->allows($actor, $permission), 403);
    }

    public function authorizeAny(MemberContext $actor, array $permissions): void
    {
        $this->authorize($actor);
        foreach ($permissions as $permission) {
            if ($this->workspace->allows($actor, $permission)) {
                return;
            }
        }
        abort(403);
    }

    public function run(MemberContext $actor, string $project, string $permission, \Closure $operation): mixed
    {
        return DB::transaction(function () use ($actor, $project, $permission, $operation) {
            $this->directory->lockAgency($actor);
            $this->authorize($actor, $permission);
            $row = $this->projects->query($actor)->where('id', $project)->lockForUpdate()->firstOrFail();

            return $operation($row);
        });
    }

    public function revision(object $row, int $revision): void
    {
        abort_unless((int) $row->revision === $revision, 409, 'This record changed. Reload before saving.');
    }

    public function editable(object $project): void
    {
        abort_if($project->archived_at !== null || in_array($project->status, ['cancelled', 'completed'], true), 409, 'Reopen or restore this Event before changing it.');
    }

    public function record(MemberContext $actor, string $project, string $event, array $metadata = []): void
    {
        $this->audit->record($actor, 'booking.'.$event, 'booking_project', $project, $metadata);
    }
}
