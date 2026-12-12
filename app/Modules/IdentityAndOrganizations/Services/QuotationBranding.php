<?php

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Support\Facades\Storage;

final class QuotationBranding
{
    public function profile(MemberContext $actor): array
    {
        $agency = DB::table('agencies')->where('id', $actor->agencyReference)->first(['name', 'phone', 'contact_email', 'timezone', 'currency', 'logo_path']);
        $data = (array) $agency;
        $settings = config('identity.settings_configuration_enabled') ? DB::table('agency_settings')->where('agency_id', $actor->agencyReference)->first() : null;
        $data['about'] = $settings?->about_us;
        $data['color'] = $settings?->client_brand_color;
        $data['logo'] = $this->image($actor, $agency->logo_path);
        $data['cover'] = $this->image($actor, $settings?->cover_path);
        unset($data['logo_path']);

        return $data;
    }

    public function catalog(MemberContext $actor, string $category, int $page): array
    {
        abort_unless(in_array($category, ['crew_roles', 'deliverable_types'], true), 422);
        if (! config('identity.settings_configuration_enabled')) {
            return ['available' => false, 'data' => [], 'total' => 0];
        }
        $rows = DB::table('agency_master_items')->where('agency_id', $actor->agencyReference)->where('category', $category)->whereNull('archived_at')->orderBy('name')->orderBy('id')->paginate(20, ['id', 'name'], 'page', $page)->toArray();

        return ['available' => true] + array_intersect_key($rows, array_flip(['data', 'total', 'current_page', 'last_page', 'per_page']));
    }

    private function image(MemberContext $actor, ?string $path): ?string
    {
        if (! $path || ! str_contains($path, $actor->agencyReference) || ! Storage::disk('local')->exists($path)) {
            return null;
        }$disk = Storage::disk('local');
        if ($disk->size($path) > 2097152) {
            return null;
        }$mime = $disk->mimeType($path);
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
    }
}
