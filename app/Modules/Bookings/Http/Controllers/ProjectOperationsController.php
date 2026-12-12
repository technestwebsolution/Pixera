<?php

namespace App\Modules\Bookings\Http\Controllers;

use App\Modules\Bookings\Http\Requests\ProjectRequest;
use App\Modules\Bookings\Services\BookingAccess;
use App\Modules\Bookings\Services\CrewAssignments;
use App\Modules\Bookings\Services\ProjectChanges;
use App\Modules\Bookings\Services\ProjectContent;
use App\Modules\Bookings\Services\ProjectDocuments;
use App\Modules\Bookings\Services\ProjectLifecycle;
use App\Modules\Bookings\Services\ProjectReads;
use App\Modules\Bookings\Services\QuotationConversion;
use App\Modules\Bookings\Services\ShootWrites;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ProjectOperationsController
{
    public function __construct(private BookingAccess $access) {}

    private function actor(Request $request): MemberContext
    {
        $actor = $request->attributes->get(MemberContext::class);
        abort_unless($actor instanceof MemberContext, 403);
        abort_unless($request->header('X-Pixera-Agency') === $actor->agencyReference, 409);
        $this->access->authorize($actor);

        return $actor;
    }

    public function read(Request $request, ProjectReads $reads): Response
    {
        $actor = $this->actor($request);
        $section = $request->route('section');
        $input = $request->validate(['period' => ['sometimes', 'in:Weekly,Monthly,Yearly'], 'search' => ['sometimes', 'string', 'max:160'], 'page' => ['sometimes', 'integer', 'between:1,10000'], 'from' => ['required_if:mode,calendar', 'date_format:Y-m-d'], 'to' => ['required_with:from', 'date_format:Y-m-d'], 'project_id' => ['sometimes', 'uuid'], 'membership_id' => ['sometimes', 'uuid'], 'status' => ['sometimes', 'in:draft,scheduled,in_progress,completed,cancelled']]);
        if ($section === 'options') {
            $data = $reads->options($actor);
        } elseif ($section === 'dashboard') {
            $data = $reads->dashboard($actor, $input['period'] ?? 'Monthly');
        } elseif ($section === 'members') {
            $data = $reads->members($actor, $input['search'] ?? '', $input['page'] ?? 1);
        } elseif ($section === 'calendar') {
            abort_unless(isset($input['from'], $input['to']), 422);
            $data = $reads->calendar($actor, $input);
        } else {
            $data = $reads->section($actor, $request->route('project'), $section, $input['page'] ?? 1);
        }

        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }

    public function shoot(Request $request, ShootWrites $shoots): Response
    {
        $actor = $this->actor($request);
        $project = $request->route('project');
        if ($request->route('action') === 'status') {
            $shoots->transition($actor, $project, $request->route('record'), $request->all());
            $id = $request->route('record');
        } else {
            $id = $shoots->save($actor, $project, $request->all(), $request->route('record'));
        }

        return response()->json(['data' => ['id' => $id]]);
    }

    public function update(Request $request, ProjectChanges $changes): Response
    {
        $changes->update($this->actor($request), $request->route('project'), $request->all());

        return response()->json(['data' => ['saved' => true]]);
    }

    public function lifecycle(Request $request, ProjectLifecycle $lifecycle): Response
    {
        $lifecycle->transition($this->actor($request), $request->route('project'), $request->all());

        return response()->json(['data' => ['saved' => true]]);
    }

    public function content(Request $request, ProjectContent $content): Response
    {
        $id = $content->save($this->actor($request), $request->route('project'), $request->route('kind'), $request->all(), $request->route('record'));

        return response()->json(['data' => ['id' => $id]]);
    }

    public function assign(Request $request, CrewAssignments $crew): Response
    {
        $actor = $this->actor($request);
        $id = $crew->assign($actor, $request->route('record'), $request->all(), $request->route('project'));

        return response()->json(['data' => ['id' => $id]]);
    }

    public function remove(Request $request, CrewAssignments $crew): Response
    {
        $input = $request->validate(['expected_revision' => ['required', 'integer']]);
        $crew->remove($this->actor($request), $request->route('project'), $request->route('record'), $input['expected_revision']);

        return response()->json(['data' => ['saved' => true]]);
    }

    public function document(Request $request, ProjectDocuments $documents): Response
    {
        $actor = $this->actor($request);
        $project = $request->route('project');
        $id = $request->route('record');
        if ($request->isMethod('get')) {
            return $documents->download($actor, $project, $id);
        }
        if ($id) {
            $documents->update($actor, $project, $id, $request->all());
        } else {
            $request->validate(['file' => ['required', 'file'], 'label' => ['required', 'string', 'max:200']]);
            $id = $documents->upload($actor, $project, $request->file('file'), $request->input('label'));
        }

        return response()->json(['data' => ['id' => $id]]);
    }

    public function conversion(Request $request, QuotationConversion $conversion): Response
    {
        $actor = $this->actor($request);
        $rules = ['revision' => ['required', 'integer', 'min:1']];
        if ($request->isMethod('post')) {
            $rules += ProjectRequest::creationRules();
        }
        $input = $request->validate($rules);
        $id = $request->route('quote');
        if ($request->isMethod('get')) {
            return response()->json(['data' => $conversion->review($actor, $id, $input['revision'])]);
        }
        abort_unless(isset($input['title'], $input['request_key']), 422);

        return response()->json(['data' => ['id' => $conversion->convert($actor, $id, $input['revision'], array_diff_key($input, ['revision' => true]))]], 201);
    }
}
