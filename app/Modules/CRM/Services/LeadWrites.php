<?php

declare(strict_types=1);

namespace App\Modules\CRM\Services;

use App\Modules\CRM\Repositories\LeadRepository;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class LeadWrites
{
    public function __construct(
        private readonly LeadDirectory $directory,
        private readonly AgencyWorkspace $workspace,
        private readonly AgencyAudit $audit,
        private readonly LeadRepository $records,
    ) {}

    public function run(MemberContext $actor, string $permission, \Closure $operation): mixed
    {
        abort_unless(config('leads.enabled'), 404);

        return DB::transaction(function () use ($actor, $permission, $operation) {
            $this->directory->profile($actor, true);
            $this->authorize($actor, $permission);
            $this->authorize($actor, 'leads.view');

            return $operation();
        });
    }

    private function authorize(MemberContext $actor, string $permission): void
    {
        abort_unless($this->workspace->allows($actor, $permission), 403);
    }

    private function activity(MemberContext $actor, string $id, string $event, ?string $message = null): void
    {
        DB::table('crm_lead_activities')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference,
            'lead_id' => $id, 'actor_id' => $actor->principalReference, 'actor_name' => $this->directory->actorName($actor),
            'event' => $event, 'message' => $message, 'created_at' => now('UTC')]);
        $this->audit->record($actor, 'lead.'.$event, 'lead', $id);
    }

    private function fields(MemberContext $actor, array $input, ?object $old = null): array
    {
        $data = array_intersect_key($input, array_flip(['name', 'phone', 'email', 'event_name', 'event_date', 'source_id', 'assigned_membership_id', 'notes']));
        if (array_key_exists('estimated_value', $input)) {
            $data['value_minor'] = LeadMoney::minor($input['estimated_value'], 'INR');
            $data['currency'] = $data['value_minor'] === null ? null : 'INR';
        } elseif ($old?->value_minor !== null) {
            $data['currency'] = 'INR';
        }
        if (array_key_exists('source_id', $input)) {
            $data['source_name'] = $input['source_id'] === null ? null
                : ($old?->source_id === $input['source_id'] ? $old->source_name : $this->directory->source($actor, $input['source_id']));
        }
        if (array_key_exists('assigned_membership_id', $input) && $input['assigned_membership_id'] !== $old?->assigned_membership_id) {
            $this->authorize($actor, 'leads.assign');
            $data['assigned_name'] = $input['assigned_membership_id'] === null ? null : $this->directory->member($actor, $input['assigned_membership_id']);
        }

        return $data;
    }

    public function create(MemberContext $actor, array $input): string
    {
        return $this->run($actor, 'leads.create', function () use ($actor, $input): string {
            $ordered = $input;
            ksort($ordered);
            $hash = hash('sha256', json_encode($ordered, JSON_THROW_ON_ERROR));
            $existing = $this->records->query($actor)->where('request_key', $input['request_key'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->request_hash, $hash), 409, 'The request key belongs to a different submission.');

                return $existing->id;
            }
            $id = (string) Str::uuid();
            DB::table('crm_leads')->insert($this->fields($actor, $input) + [
                'id' => $id, 'agency_id' => $actor->agencyReference, 'request_key' => $input['request_key'], 'request_hash' => $hash,
                'created_by' => $actor->principalReference, 'updated_by' => $actor->principalReference,
                'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            $this->activity($actor, $id, 'created');
            if (! empty($input['follow_up_date'])) {
                $this->authorize($actor, 'leads.follow-ups.manage');
                $this->newFollowUp($actor, $id, $input['follow_up_date'], $input['follow_up_time'] ?? null, 'follow_up_time');
            }

            return $id;
        });
    }

    public function mutate(MemberContext $actor, string $id, string $operation, array $input, ?string $followId = null): void
    {
        $permission = ['update' => 'leads.update', 'assignment' => 'leads.assign', 'stage' => 'leads.change-stage',
            'archive' => 'leads.archive', 'restore' => 'leads.restore', 'note' => 'leads.notes.create'][$operation] ?? 'leads.follow-ups.manage';
        $this->run($actor, $permission, function () use ($actor, $id, $operation, $input, $followId): void {
            $record = $this->records->query($actor)->where('id', $id)->first();
            abort_unless($record !== null, 404);
            abort_unless((int) $record->revision === (int) $input['expected_revision'], 409, 'This lead changed. Reload before saving.');
            abort_if($record->archived_at !== null && $operation !== 'restore', 409, 'Restore the lead before editing.');
            $changes = match ($operation) {
                'update', 'assignment' => $this->fields($actor, $input, $record),
                'stage' => $this->stage($record, $input),
                'archive' => ['archived_at' => now('UTC')],
                'restore' => ['archived_at' => null],
                default => [],
            };
            if ($operation === 'restore') {
                abort_unless($record->archived_at !== null, 409);
            }
            if (in_array($operation, ['schedule', 'reschedule', 'complete', 'cancel'], true)) {
                $this->followUp($actor, $record, $operation, $input, $followId);
            }
            DB::table('crm_leads')->where('id', $id)->where('agency_id', $actor->agencyReference)
                ->update($changes + ['revision' => $record->revision + 1, 'updated_by' => $actor->principalReference, 'updated_at' => now('UTC')]);
            $message = $input['message'] ?? $input['reason'] ?? $input['completion_note'] ?? null;
            if ($operation === 'stage') {
                $message = $record->stage.' → '.$input['stage'].($message ? ' · '.$message : '');
            }
            if ($operation === 'assignment' || ($operation === 'update' && array_key_exists('assigned_name', $changes))) {
                $message = 'Assigned to '.($changes['assigned_name'] ?? 'no member');
            }
            $this->activity($actor, $id, $operation, $message);
            if ($operation === 'update' && array_key_exists('notes', $changes) && $changes['notes'] !== $record->notes) {
                $this->activity($actor, $id, 'notes_edited', $changes['notes']);
            }
            if ($operation === 'update' && array_key_exists('assigned_membership_id', $changes) && $record->assigned_membership_id !== $changes['assigned_membership_id']) {
                $this->activity($actor, $id, 'assignment');
            }
        });
    }

    private function stage(object $lead, array $input): array
    {
        abort_if(config('clients.enabled') && $input['stage'] === 'won' && empty($lead->client_id), 409, 'Use the client conversion workflow to mark this lead Won.');
        $reason = trim($input['reason'] ?? '');
        abort_if($lead->stage === $input['stage'], 409, 'This stage is already selected.');

        return ['stage' => $input['stage'], 'outcome_reason' => $reason ?: null,
            'outcome_at' => in_array($input['stage'], ['won', 'lost'], true) ? now('UTC') : null];
    }

    /** @return array{due_time?: string|null} */
    private function followUpTime(?string $time, string $field = 'due_time'): array
    {
        if ($this->records->supportsFollowUpTime()) {
            return ['due_time' => $time];
        }
        if ($time !== null) {
            throw ValidationException::withMessages([$field => 'This studio currently supports date-only follow-ups.']);
        }

        return [];
    }

    private function upcomingDate(MemberContext $actor, string $date, string $field = 'due_date'): string
    {
        if ($date < $this->records->today($actor)) {
            throw ValidationException::withMessages([$field => 'Choose today or a future date in the studio time zone.']);
        }

        return $date;
    }

    private function newFollowUp(MemberContext $actor, string $id, string $date, ?string $time = null, string $field = 'due_time'): void
    {
        DB::table('crm_lead_follow_ups')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference,
            'lead_id' => $id, 'due_date' => $this->upcomingDate($actor, $date, $field === 'follow_up_time' ? 'follow_up_date' : 'due_date'), ...$this->followUpTime($time, $field), 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $this->activity($actor, $id, 'follow_up_scheduled');
    }

    private function followUp(MemberContext $actor, object $lead, string $operation, array $input, ?string $followId): void
    {
        $query = DB::table('crm_lead_follow_ups')->where('agency_id', $actor->agencyReference)->where('lead_id', $lead->id)->where('status', 'active');
        if ($operation === 'schedule') {
            abort_if((clone $query)->exists(), 409, 'Reschedule or finish the current follow-up.');
            $this->newFollowUp($actor, $lead->id, $input['due_date'], $input['due_time'] ?? null);

            return;
        }
        abort_unless((clone $query)->where('id', $followId)->exists(), 404);
        $changes = $operation === 'reschedule' ? ['due_date' => $this->upcomingDate($actor, $input['due_date']), ...$this->followUpTime($input['due_time'] ?? null)]
            : ['status' => $operation === 'complete' ? 'completed' : 'cancelled', 'completion_note' => $input['completion_note'] ?? null, 'finished_at' => now('UTC')];
        $query->where('id', $followId)->update($changes + ['updated_at' => now('UTC')]);
    }
}
