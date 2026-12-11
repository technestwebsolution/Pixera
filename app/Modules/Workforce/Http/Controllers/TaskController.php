<?php

namespace App\Modules\Workforce\Http\Controllers;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use App\Modules\Workforce\Http\Requests\TaskRequest;
use App\Modules\Workforce\Repositories\TaskRecords;
use App\Modules\Workforce\Services\TaskAccess;
use App\Modules\Workforce\Services\TaskDocuments;
use App\Modules\Workforce\Services\TaskWrites;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class TaskController
{
    public function __construct(private TaskAccess $access, private TaskRecords $records, private TaskWrites $writes, private TaskDocuments $documents, private WorkforceDirectory $directory) {}

    public function index(TaskRequest $request): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $this->access->authorize($actor);
        $input = $request->validated();
        $query = $this->records->query($actor);
        if (! empty($input['search'])) {
            $term = '%'.addcslashes($input['search'], '%_\\').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $term)->orWhere('description', 'like', $term));
        }
        $rows = $query->orderBy('deadline')->orderBy('id')->paginate(20, ['id', 'title', 'priority', 'deadline', 'status', 'revision', 'assigned_membership_id', 'event_id'], 'page', $input['page'] ?? 1);
        $names = $this->directory->names($actor, $rows->pluck('assigned_membership_id'));
        $rows->through(function ($row) use ($names) {
            $row->assignee_name = $names[$row->assigned_membership_id] ?? 'Studio member';

            return $row;
        });

        return response()->json(['data' => $rows->toArray()])->header('Cache-Control', 'private, no-store');
    }

    public function show(TaskRequest $request): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $this->access->authorize($actor);
        $task = (array) $this->records->find($actor, $request->route('task'));
        unset($task['request_hash'], $task['request_key'], $task['agency_id']);
        $task['can_work'] = ($this->access->manages($actor) || $task['assigned_membership_id'] === $actor->membershipReference) && $this->access->submits($actor);
        $task['can_review'] = $this->access->reviews($actor);
        $documents = DB::table('workforce_task_documents')->where('agency_id', $actor->agencyReference)->where('task_id', $task['id'])->orderBy('created_at')->orderBy('id')->paginate(25, ['id', 'mime', 'submission_round', 'created_at'], 'document_page', $request->validated('document_page', 1))->toArray();
        $task['documents'] = $documents['data'];
        $task['documents_page'] = array_diff_key($documents, ['data' => true]);
        $task['history'] = DB::table('workforce_task_history')->where('agency_id', $actor->agencyReference)->where('task_id', $task['id'])->orderByDesc('task_revision')->paginate(25, ['action', 'from_status', 'to_status', 'reason', 'task_revision', 'created_at'], 'page', $request->validated('page', 1))->toArray();

        return response()->json(['data' => $task])->header('Cache-Control', 'private, no-store');
    }

    public function members(TaskRequest $request): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $this->access->authorize($actor, 'tasks.manage');
        $query = $this->directory->people($actor)->where('members.status', 'active')->where('members.onboarding_status', 'ready')->where('people.identity_status', 'active');
        if ($term = $request->validated('search')) {
            $query->where('people.name', 'like', '%'.addcslashes($term, '%_\\').'%');
        }

        return response()->json(['data' => $query->orderBy('people.name')->orderBy('members.id')->paginate(20, ['members.id', 'people.name'], 'page', $request->validated('page', 1))->toArray()]);
    }

    public function store(TaskRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->writes->create($request->attributes->get(MemberContext::class), $request->validated())], 201);
    }

    public function transition(TaskRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->writes->transition($request->attributes->get(MemberContext::class), $request->route('task'), $request->validated())]);
    }

    public function upload(TaskRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->documents->upload($request->attributes->get(MemberContext::class), $request->route('task'), $request->file('file'), $request->integer('expected_revision'))], 201);
    }

    public function download(TaskRequest $request): BinaryFileResponse
    {
        $file = $this->documents->download($request->attributes->get(MemberContext::class), $request->route('task'), $request->route('document'));

        return response()->download($file['path'], 'completed-photograph'.($file['mime'] === 'image/png' ? '.png' : '.jpg'), ['Content-Type' => $file['mime'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
