<?php

namespace App\Modules\Bookings\Services;

use App\Modules\CRM\Contracts\ClientCatalog;
use App\Modules\Finance\Contracts\PaymentAccounts;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Support\Facades\Validator;

final class ProjectChanges
{
    public function __construct(private BookingAccess $access, private ClientCatalog $clients, private ProjectPricing $pricing) {}

    public function update(MemberContext $actor, string $id, array $input): void
    {
        $data = Validator::make($input, ['title' => ['required', 'string', 'max:200'], 'location' => ['nullable', 'string', 'max:500'], 'description' => ['nullable', 'string', 'max:5000'], 'client_id' => ['nullable', 'uuid'], 'expected_revision' => ['required', 'integer'], 'pricing' => ['sometimes', 'array']])->validate();
        $this->access->run($actor, $id, 'projects.update', function (object $row) use ($actor, $id, $data): void {
            $this->access->editable($row);
            $this->access->revision($row, $data['expected_revision']);
            if (! empty($data['client_id'])) {
                $this->clients->resolve($actor, $data['client_id'], $row->client_id === $data['client_id']);
            }
            if (app(PaymentAccounts::class)->frozen($actor, $id)) {
                abort_if(isset($data['pricing']) || (array_key_exists('client_id', $data) && $data['client_id'] !== $row->client_id), 409, 'Preserve the client and agreed commercial obligation after confirmation.');
            }
            $values = array_intersect_key($data, array_flip(['title', 'location', 'description', 'client_id']));
            if (isset($data['pricing'])) {
                abort_unless($row->status === 'draft' && ! $row->quotation_id, 409, 'Agreed pricing is immutable after confirmation or quotation conversion.');
                $snapshot = $this->pricing->snapshot($data['pricing']);
                $values += ['commercial_snapshot' => json_encode($snapshot), 'currency' => $snapshot['currency']];
            }
            DB::table('booking_projects')->where('agency_id', $actor->agencyReference)->where('id', $id)->update($values + ['revision' => $row->revision + 1, 'updated_at' => now('UTC')]);
            $this->access->record($actor, $id, 'updated');
        });
    }
}
