<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Repositories\Projects;
use App\Modules\CRM\Contracts\ClientCatalog;
use App\Modules\CRM\Contracts\LeadReads;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProjectCreation
{
    public function __construct(private Projects $projects, private WorkforceDirectory $directory, private AgencyWorkspace $workspace, private ClientCatalog $clients, private AgencyAudit $audit, private ProjectPricing $pricing, private ShootWrites $shoots, private ProjectContent $content, private LeadReads $leads) {}

    public function create(MemberContext $actor, array $data): string
    {
        abort_unless(config('bookings.enabled'), 404);

        return DB::transaction(function () use ($actor, $data): string {
            $this->directory->lockAgency($actor);
            abort_unless($this->workspace->allows($actor, 'projects.view') && $this->workspace->allows($actor, 'projects.create'), 403);
            $hash = hash('sha256', json_encode($data));
            $previous = $this->projects->query($actor)->where('request_key', $data['request_key'])->first();
            if ($previous) {
                abort_unless(hash_equals($previous->request_hash, $hash), 409);

                return $previous->id;
            }
            if (! empty($data['client_id'])) {
                $this->clients->resolve($actor, $data['client_id']);
            }
            if (! empty($data['lead_id'])) {
                abort_unless(config('leads.enabled') && $this->workspace->allows($actor, 'leads.view'), 403);
                $linked = $this->leads->details($actor, $data['lead_id'])['lead'];
                abort_if(! empty($linked->client_id) && ! empty($data['client_id']) && $linked->client_id !== $data['client_id'], 422, 'Use the linked Lead client.');
                if (! empty($linked->client_id) && empty($data['client_id'])) {
                    $data['client_id'] = $linked->client_id;
                    $this->clients->resolve($actor, $data['client_id']);
                }
            }
            $snapshot = isset($data['pricing']) ? $this->pricing->snapshot($data['pricing']) : null;
            $year = now($this->directory->timezone($actor))->year;
            DB::table('booking_sequences')->insertOrIgnore(['agency_id' => $actor->agencyReference, 'year' => $year, 'last_number' => 0]);
            $sequence = DB::table('booking_sequences')->where('agency_id', $actor->agencyReference)->where('year', $year);
            $number = $sequence->lockForUpdate()->value('last_number') + 1;
            $sequence->update(['last_number' => $number]);
            $id = (string) Str::uuid();
            $values = array_intersect_key($data, array_flip(['title', 'client_id', 'lead_id', 'event_type', 'location', 'description', 'request_key']));
            if ($snapshot) {
                $values += ['currency' => $snapshot['currency'], 'commercial_snapshot' => json_encode($snapshot)];
            }
            DB::table('booking_projects')->insert($values + ['id' => $id, 'agency_id' => $actor->agencyReference, 'number' => sprintf('PRJ-%d-%04d', $year, $number), 'request_hash' => $hash, 'created_by' => $actor->principalReference, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            foreach ($data['shoots'] ?? [] as $index => $shoot) {
                $this->saveRow("shoots.{$index}", fn () => $this->shoots->save($actor, $id, $shoot));
            }
            if (! empty($data['internal_notes'])) {
                $this->content->save($actor, $id, 'notes', ['content' => $data['internal_notes']]);
            }
            foreach ($data['deliverables'] ?? [] as $index => $deliverable) {
                $this->saveRow("deliverables.{$index}", fn () => $this->content->save($actor, $id, 'deliverables', $deliverable));
            }
            $this->audit->record($actor, 'booking.project.created', 'booking_project', $id);

            return $id;
        });
    }

    private function saveRow(string $path, callable $save): void
    {
        try {
            $save();
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $errors[$path.'.'.$key] = $messages;
            }

            throw ValidationException::withMessages($errors)->status($exception->status);
        }
    }
}
