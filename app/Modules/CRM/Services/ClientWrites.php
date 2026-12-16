<?php

namespace App\Modules\CRM\Services;

use App\Modules\CRM\Repositories\ClientRepository;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ClientWrites
{
    public function __construct(private ClientRepository $records, private AgencyWorkspace $workspace, private LeadDirectory $directory, private AgencyAudit $audit) {}

    public function run(MemberContext $actor, string $permission, \Closure $operation): mixed
    {
        abort_unless(config('clients.enabled'), 404);

        return DB::transaction(function () use ($actor, $permission, $operation) {
            $this->directory->profile($actor, true);
            $this->authorize($actor, 'clients.view');
            $this->authorize($actor, $permission);

            return $operation();
        });
    }

    public function authorize(MemberContext $actor, string $permission): void
    {
        abort_unless($this->workspace->allows($actor, $permission), 403);
    }

    public function activity(MemberContext $actor, string $id, string $event): void
    {
        DB::table('crm_client_activities')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'client_id' => $id, 'actor_id' => $actor->principalReference, 'event' => $event, 'created_at' => now('UTC')]);
        $this->audit->record($actor, 'client.'.$event, 'client', $id);
    }

    private function duplicateCheck(MemberContext $actor, array $input, ?string $except = null): void
    {
        $matches = $this->records->matches($actor, $input, $except);
        if (! empty($input['phone']) && ! empty($input['email'])) {
            $base = $this->records->query($actor)->when($except, fn ($q) => $q->where('id', '!=', $except));
            $phoneExists = (clone $base)->where('phone', $input['phone'])->exists();
            $emailExists = (clone $base)->where('email', $input['email'])->exists();
            $shared = (clone $base)->where('phone', $input['phone'])->where('email', $input['email'])->exists();
            if ($phoneExists && $emailExists && ! $shared) {
                throw ValidationException::withMessages(['duplicate_reviewed' => 'Phone and email match different clients. Resolve the contact conflict.']);
            }
        }
        $phone = array_filter($matches, fn ($r) => ! empty($input['phone']) && $r->phone === $input['phone']);
        $email = array_filter($matches, fn ($r) => ! empty($input['email']) && $r->email === $input['email']);
        if ($phone && $email && ! array_intersect(array_column($phone, 'id'), array_column($email, 'id'))) {
            throw ValidationException::withMessages(['duplicate_reviewed' => 'Phone and email match different clients. Resolve the contact conflict.']);
        }
        if ($matches && empty($input['duplicate_reviewed'])) {
            throw ValidationException::withMessages(['duplicate_reviewed' => 'Review the matching clients and explicitly confirm a separate client.']);
        }
    }

    public function requestHash(array $input): string
    {
        ksort($input);

        return hash('sha256', json_encode($input));
    }

    public function create(MemberContext $actor, array $input): string
    {
        return $this->run($actor, 'clients.create', function () use ($actor, $input) {
            Validator::make($input, ['name' => ['required', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'regex:/\A\+?[0-9]{6,15}\z/'], 'email' => ['nullable', 'email:rfc', 'max:254'], 'city' => ['nullable', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:5000'], 'request_key' => ['required', 'uuid']])->validate();
            $hash = $this->requestHash($input);
            $old = $this->records->query($actor)->where('request_key', $input['request_key'])->first();
            if ($old) {
                abort_unless(hash_equals($old->request_hash, $hash), 409);

                return $old->id;
            }
            $this->duplicateCheck($actor, $input);
            $id = (string) Str::uuid();
            DB::table('crm_clients')->insert(array_intersect_key($input, array_flip(['name', 'phone', 'email', 'city', 'notes'])) + ['id' => $id, 'agency_id' => $actor->agencyReference, 'request_key' => $input['request_key'], 'request_hash' => $hash, 'created_by' => $actor->principalReference, 'updated_by' => $actor->principalReference, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            $this->activity($actor, $id, 'created');

            return $id;
        });
    }

    public function mutate(MemberContext $actor, string $id, string $operation, array $input): void
    {
        $this->run($actor, 'clients.'.($operation === 'update' ? 'update' : $operation), function () use ($actor, $id, $operation, $input) {
            $old = $this->records->find($actor, $id);
            abort_unless((int) $old->revision === (int) $input['expected_revision'], 409, 'This client changed. Reload before saving.');
            if ($operation === 'update') {
                abort_if($old->archived_at !== null, 409, 'Restore this client before editing.');
                $this->duplicateCheck($actor, $input + (array) $old, $id);
                $data = array_intersect_key($input, array_flip(['name', 'phone', 'email', 'city', 'notes']));
            } else {
                $data = ['archived_at' => $operation === 'archive' ? now('UTC') : null];
            }
            $this->records->query($actor)->where('id', $id)->update($data + ['revision' => $old->revision + 1, 'updated_by' => $actor->principalReference, 'updated_at' => now('UTC')]);
            $this->activity($actor, $id, $operation === 'update' ? 'updated' : ($operation === 'archive' ? 'archived' : 'restored'));
        });
    }
}
