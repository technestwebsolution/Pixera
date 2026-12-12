<?php

namespace App\Modules\Workforce\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use App\Modules\Workforce\Repositories\TaskRecords;
use DomainException;
use Illuminate\Support\Str;

final class TaskWrites
{
    public function __construct(private TaskAccess $access, private TaskRecords $records, private TaskWorkflow $workflow, private WorkforceDirectory $directory, private AgencyAudit $audit) {}

    public function create(MemberContext $actor, array $input): object
    {
        return $this->access->run($actor, 'tasks.manage', function () use ($actor, $input): object {
            ksort($input);
            $hash = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
            $old = DB::table('workforce_tasks')->where('agency_id', $actor->agencyReference)->where('request_key', $input['request_key'])->first();
            if ($old) {
                abort_unless(hash_equals($hash, $old->request_hash), 409, 'This operation key belongs to different task details.');

                return $old;
            }
            $this->directory->people($actor)->where('members.id', $input['assigned_membership_id'])->where('members.status', 'active')->where('members.onboarding_status', 'ready')->where('people.identity_status', 'active')->firstOrFail();
            if (! empty($input['event_id'])) {
                DB::table('booking_projects')->where('agency_id', $actor->agencyReference)->where('id', $input['event_id'])->firstOrFail();
            }
            $id = (string) Str::uuid();
            DB::table('workforce_tasks')->insert(['id' => $id, 'agency_id' => $actor->agencyReference, 'event_id' => $input['event_id'] ?? null,
                'assigned_membership_id' => $input['assigned_membership_id'], 'title' => $input['title'], 'description' => $input['description'],
                'priority' => $input['priority'], 'deadline' => $input['deadline'], 'status' => 'todo', 'revision' => 1,
                'request_key' => $input['request_key'], 'request_hash' => $hash, 'created_by' => $actor->principalReference, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            $task = $this->records->find($actor, $id);
            $this->history($actor, $task, 'created', null, null);

            return $task;
        });
    }

    public function transition(MemberContext $actor, string $id, array $input): object
    {
        $review = in_array($input['action'], ['approve', 'request_revision'], true);

        return $this->access->run($actor, $review ? 'tasks.review' : 'tasks.submit', function () use ($actor, $id, $input, $review): object {
            $task = $this->records->find($actor, $id, true);
            abort_unless((int) $task->revision === (int) $input['expected_revision'], 409, 'This task changed. Reload it before saving.');
            if (! $review) {
                abort_unless($this->access->manages($actor) || $task->assigned_membership_id === $actor->membershipReference, 403);
            }
            try {
                $next = $this->workflow->transition($task->status, $input['action']);
            } catch (DomainException $error) {
                abort(409, $error->getMessage());
            }
            if ($input['action'] === 'submit') {
                abort_unless(DB::table('workforce_task_documents')->where('agency_id', $actor->agencyReference)->where('task_id', $id)->where('submission_round', $this->round($actor, $id))->exists(), 422, 'Upload completed photographs for this review round first.');
            }
            $previous = $task->status;
            DB::table('workforce_tasks')->where('agency_id', $actor->agencyReference)->where('id', $id)->update(['status' => $next, 'revision' => $task->revision + 1, 'updated_at' => now('UTC')]);
            $task = $this->records->find($actor, $id);
            $this->history($actor, $task, $input['action'], $previous, $input['reason'] ?? null);

            return $task;
        });
    }

    public function round(MemberContext $actor, string $id): int
    {
        return DB::table('workforce_task_history')->where('agency_id', $actor->agencyReference)->where('task_id', $id)->where('action', 'submit')->count() + 1;
    }

    public function history(MemberContext $actor, object $task, string $action, ?string $previous, ?string $reason): void
    {
        DB::table('workforce_task_history')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'task_id' => $task->id, 'action' => $action,
            'from_status' => $previous, 'to_status' => $task->status, 'reason' => $reason, 'task_revision' => $task->revision, 'actor_user_id' => $actor->principalReference, 'created_at' => now('UTC')]);
        $this->audit->record($actor, 'task.'.$action, 'task', $task->id, ['revision' => $task->revision, 'from' => $previous, 'to' => $task->status]);
    }
}
