<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Repositories\Projects;
use App\Modules\Finance\Contracts\AcceptedQuotation;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;

final class QuotationConversion
{
    public function __construct(private AcceptedQuotation $quotations, private ProjectCreation $create, private Projects $projects, private BookingAccess $access, private WorkforceDirectory $directory) {}

    public function review(MemberContext $actor, string $quote, int $revision): array
    {
        $this->access->authorize($actor, 'projects.convert');
        $snapshot = $this->quotations->snapshot($actor, $quote, $revision);
        if (config('payments.enabled')) {
            $linked = $this->projects->query($actor)->where('quotation_id', $quote)->first(['id', 'quotation_revision']);
            abort_if($linked && (int) $linked->quotation_revision !== $revision, 409, 'This quotation already belongs to an Event. Review commercial revisions separately before creating another obligation.');
        }
        $existing = $this->projects->query($actor)->where('quotation_id', $quote)->where('quotation_revision', $revision)->value('id');

        return ['snapshot' => $snapshot, 'project_id' => $existing, 'review_required' => 'Review shoot dates, complete timestamps, crew roles and deliverable deadlines. Nothing is scheduled automatically.'];
    }

    public function convert(MemberContext $actor, string $quote, int $revision, array $input): string
    {
        return DB::transaction(function () use ($actor, $quote, $revision, $input): string {
            $this->directory->lockAgency($actor);
            $review = $this->review($actor, $quote, $revision);
            if ($review['project_id']) {
                return $review['project_id'];
            }
            $snapshot = $review['snapshot'];
            abort_if(! empty($input['pricing']), 422, 'Accepted quotation pricing is preserved.');
            abort_if(! empty($snapshot['client_id']) && ! empty($input['client_id']) && $input['client_id'] !== $snapshot['client_id'], 422, 'Preserve the accepted quotation client.');
            $data = array_diff_key($input, ['pricing' => true, 'lead_id' => true]);
            if (! empty($snapshot['client_id'])) {
                $data['client_id'] = $snapshot['client_id'];
            }
            $data['deliverables'] = array_merge($input['deliverables'] ?? [], array_map(fn ($item) => ['title' => $item['heading'], 'description' => $item['description'] ?? null], $snapshot['deliverables'] ?? []));
            $data['location'] = $input['location'] ?? $snapshot['location'] ?? null;
            $data['event_type'] = $input['event_type'] ?? $snapshot['event_name'] ?? null;
            $data += ['client_id' => $snapshot['client_id'], 'lead_id' => $snapshot['lead_id']];
            $id = $this->create->create($actor, $data);
            DB::table('booking_projects')->where('agency_id', $actor->agencyReference)->where('id', $id)->update(['quotation_id' => $quote, 'quotation_revision' => $revision, 'currency' => $snapshot['currency'], 'commercial_snapshot' => json_encode($snapshot)]);
            $this->access->record($actor, $id, 'quotation.converted', ['quotation_id' => $quote, 'revision' => $revision]);

            return $id;
        });
    }
}
