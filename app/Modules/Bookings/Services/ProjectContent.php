<?php

namespace App\Modules\Bookings\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class ProjectContent
{
    public function __construct(private BookingAccess $access, private LeadDirectory $members, private WorkforceDirectory $directory) {}

    public function save(MemberContext $actor, string $project, string $kind, array $input, ?string $id = null): string
    {
        abort_unless(in_array($kind, ['notes', 'deliverables'], true), 404);
        $rules = $kind === 'notes' ? ['content' => ['required', 'string', 'max:10000']] : BookingRules::deliverable();
        $data = Validator::make($input, $rules + ['expected_revision' => [$id ? 'required' : 'sometimes', 'integer'], 'archive' => ['sometimes', 'boolean']])->validate();

        return $this->access->run($actor, $project, 'projects.'.($kind === 'notes' ? 'notes' : 'deliverables').'.manage', function (object $parent) use ($actor, $project, $kind, $data, $id): string {
            $this->access->editable($parent);
            $query = DB::table('booking_'.$kind)->where('agency_id', $actor->agencyReference)->where('project_id', $project);
            $old = $id ? (clone $query)->where('id', $id)->firstOrFail() : null;
            if ($old) {
                $this->access->revision($old, $data['expected_revision']);
            }
            $values = array_diff_key($data, ['expected_revision' => true, 'archive' => true]);
            if ($kind === 'deliverables') {
                $this->relationships($actor, $project, $data);
                $target = $data['status'] ?? $old->status ?? 'pending';
                $allowed = ['pending' => ['in_progress', 'cancelled'], 'in_progress' => ['in_review', 'completed', 'cancelled'], 'in_review' => ['in_progress', 'completed', 'cancelled'], 'completed' => ['in_progress', 'delivered'], 'delivered' => ['in_progress'], 'cancelled' => ['pending']];
                abort_if($old && $target !== $old->status && ! in_array($target, $allowed[$old->status], true), 409, 'Unsupported deliverable transition.');
                abort_if(! $old && ! in_array($target, ['pending', 'in_progress'], true), 422, 'New deliverables start pending or in progress.');
                $values['completed_at'] = in_array($target, ['completed', 'delivered'], true) ? ($old->completed_at ?? now('UTC')) : null;
            }
            $values += ['updated_at' => now('UTC')];
            if (array_key_exists('archive', $data)) {
                $values['archived_at'] = $data['archive'] ? now('UTC') : null;
            }
            $id ??= (string) Str::uuid();
            if ($old) {
                (clone $query)->where('id', $id)->update($values + ['revision' => $old->revision + 1]);
            } else {
                $extra = $kind === 'notes' ? ['author_id' => $actor->principalReference] : [];
                DB::table('booking_'.$kind)->insert($values + $extra + ['id' => $id, 'agency_id' => $actor->agencyReference, 'project_id' => $project, 'created_at' => now('UTC')]);
            }
            $this->access->record($actor, $project, $kind.($old ? '.updated' : '.created'), ['record_id' => $id]);

            return $id;
        });
    }

    private function relationships(MemberContext $actor, string $project, array $data): void
    {
        if (! empty($data['responsible_id'])) {
            $this->members->member($actor, $data['responsible_id']);
        }
        if (! empty($data['event_id'])) {
            abort_unless(DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $project)->where('id', $data['event_id'])->exists(), 422, 'Select a shoot from this Event.');
        }
        if (! empty($data['type'])) {
            $this->directory->masterItem($actor, 'deliverable_types', $data['type']);
        }
    }
}
