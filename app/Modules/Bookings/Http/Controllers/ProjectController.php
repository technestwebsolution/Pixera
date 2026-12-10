<?php

namespace App\Modules\Bookings\Http\Controllers;

use App\Modules\Bookings\Http\Requests\ProjectRequest;
use App\Modules\Bookings\Repositories\Projects;
use App\Modules\Bookings\Services\ProjectCreation;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Illuminate\Http\JsonResponse;

final class ProjectController
{
    public function __construct(private Projects $projects, private AgencyWorkspace $workspace) {}

    public function index(ProjectRequest $request): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $this->authorize($request, $actor);

        return response()->json(['data' => $this->projects->listing($actor, $request->validated())])->header('Cache-Control', 'private, no-store');
    }

    public function store(ProjectRequest $request, ProjectCreation $creation): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $this->authorize($request, $actor);
        $id = $creation->create($actor, $request->validated());

        return response()->json(['data' => ['id' => $id]], 201)->header('Cache-Control', 'private, no-store');
    }

    private function authorize(ProjectRequest $request, MemberContext $actor): void
    {
        abort_unless(config('bookings.enabled'), 404);
        abort_unless($request->header('X-Pixera-Agency') === $actor->agencyReference, 409);
        abort_unless($this->workspace->allows($actor, 'projects.view'), 403);
    }
}
