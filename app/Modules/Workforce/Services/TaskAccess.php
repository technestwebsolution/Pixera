<?php

namespace App\Modules\Workforce\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase;

final class TaskAccess
{
    public const PERMISSIONS = ['tasks.view' => 'View assigned tasks', 'tasks.manage' => 'Create and manage all studio tasks', 'tasks.review' => 'Review submitted studio tasks', 'tasks.submit' => 'Work on assigned tasks and submit completed photographs'];

    public function __construct(private AgencyWorkspace $workspace, private LeadDirectory $directory) {}

    public function authorize(MemberContext $actor, string $permission = 'tasks.view'): void
    {
        abort_unless(config('tasks.enabled') && config('identity.runtime_enabled') && config('identity.administration_enabled'), 404);
        $isolated = app()->environment('testing') && config('database.default') === 'sqlite' && config('database.connections.sqlite.database') === ':memory:';
        abort_unless(config('tenancy.enabled') || $isolated, 503, 'Tasks requires the dedicated studio database.');
        abort_unless($this->workspace->allows($actor, 'tasks.view') && $this->workspace->allows($actor, $permission), 403);
    }

    public function submits(MemberContext $actor): bool
    {
        return $this->workspace->allows($actor, 'tasks.submit');
    }

    public function manages(MemberContext $actor): bool
    {
        return $this->workspace->allows($actor, 'tasks.manage');
    }

    public function reviews(MemberContext $actor): bool
    {
        return $this->workspace->allows($actor, 'tasks.review');
    }

    public function run(MemberContext $actor, string $permission, \Closure $operation): mixed
    {
        return TenantDatabase::transaction(function () use ($actor, $permission, $operation) {
            $this->directory->profile($actor, true);
            $this->authorize($actor, $permission);

            return $operation();
        });
    }
}
