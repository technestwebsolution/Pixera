<?php

namespace App\Modules\CRM\Repositories;

use App\Modules\CRM\Contracts\ClientReads;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Database\Query\Builder;

final class ClientRepository implements ClientReads
{
    public function query(MemberContext $actor): Builder
    {
        return DB::table('crm_clients')->where('agency_id', $actor->agencyReference);
    }

    public function find(MemberContext $actor, string $id): object
    {
        return $this->query($actor)->where('id', $id)->firstOrFail();
    }

    public function matches(MemberContext $actor, array $input, ?string $except = null): array
    {
        if (empty($input['phone']) && empty($input['email'])) {
            return [];
        }

        return $this->query($actor)->when($except, fn ($q) => $q->where('id', '!=', $except))->where(function ($q) use ($input) {
            if (! empty($input['phone'])) {
                $q->orWhere('phone', $input['phone']);
            }if (! empty($input['email'])) {
                $q->orWhere('email', mb_strtolower($input['email']));
            }
        })->orderBy('id')->limit(6)->get(['id', 'name', 'phone', 'email', 'archived_at'])->all();
    }

    public function listing(MemberContext $actor, array $input): array
    {
        $q = $this->query($actor);
        $status = $input['status'] ?? 'active';
        if ($status !== 'all') {
            $status === 'archived' ? $q->whereNotNull('archived_at') : $q->whereNull('archived_at');
        }
        if (! empty($input['search'])) {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($input['search'])).'%';
            $q->where(function ($q) use ($term) {
                foreach (['name', 'phone', 'email', 'city'] as $c) {
                    $q->orWhereRaw('LOWER('.$c.') LIKE ?', [$term]);
                }
            });
        }
        match ($input['sort'] ?? 'newest') {
            'name' => $q->orderBy('name'),'oldest' => $q->orderBy('created_at'),default => $q->orderByDesc('created_at')
        };

        return $q->orderBy('id')->paginate(20, ['id', 'name', 'phone', 'email', 'city', 'archived_at', 'revision', 'created_at'], 'page', $input['page'] ?? 1)->toArray();
    }

    public function summary(MemberContext $actor): array
    {
        $row = $this->query($actor)->selectRaw('COUNT(*) as total, SUM(CASE WHEN archived_at IS NULL THEN 1 ELSE 0 END) as active')->first();

        return ['total' => (int) $row->total, 'active' => (int) $row->active, 'archived' => (int) $row->total - (int) $row->active];
    }

    public function activity(MemberContext $actor, string $id, int $page): array
    {
        $this->find($actor, $id);

        return DB::table('crm_client_activities')->where('agency_id', $actor->agencyReference)->where('client_id', $id)->orderByDesc('created_at')->orderBy('id')->paginate(20, ['id', 'event', 'created_at'], 'page', $page)->toArray();
    }

    public function leads(MemberContext $actor, string $id, int $page): array
    {
        $this->find($actor, $id);

        return DB::table('crm_leads')->where('agency_id', $actor->agencyReference)->where('client_id', $id)->orderByDesc('created_at')->orderBy('id')->paginate(20, ['id', 'name', 'event_name', 'stage', 'archived_at'], 'page', $page)->toArray();
    }
}
