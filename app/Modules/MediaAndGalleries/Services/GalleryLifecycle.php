<?php

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryGrant;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;

final class GalleryLifecycle
{
    public function __construct(private AgencyWorkspace $workspace, private LeadDirectory $directory, private AgencyAudit $audit) {}

    public function change(MemberContext $actor, string $id, int $generation, bool $restore): Gallery
    {
        abort_if(config('tenancy.enabled') && ! MediaDatabase::tenantEnabled(), 503, 'Gallery tenant persistence must be activated first.');

        return MediaDatabase::transaction(function () use ($actor, $id, $generation, $restore): Gallery {
            $this->directory->profile($actor, true);
            abort_unless($this->workspace->allows($actor, 'agency.settings.update'), 403);
            $gallery = Gallery::query()->where('agency_id', $actor->agencyReference)->where('id', $id)->lockForUpdate()->firstOrFail();
            abort_if((bool) ($gallery->is_locked ?? false) && ! $this->workspace->isAdministrator($actor), 403, 'This gallery is locked. Only an agency administrator can access it.');
            abort_unless((int) $gallery->lifecycle_generation === $generation, 409, 'This gallery changed. Reload before saving.');
            abort_unless($restore ? $gallery->status === 'archived' : in_array($gallery->status, ['draft', 'published'], true), 409);
            $gallery->forceFill(['status' => $restore ? 'draft' : 'archived', 'lifecycle_generation' => $generation + 1])->save();
            GalleryGrant::query()->where('agency_id', $actor->agencyReference)->where('gallery_id', $id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $this->audit->record($actor, $restore ? 'gallery.restored' : 'gallery.archived', 'gallery', $id, ['lifecycle_generation' => $generation + 1]);

            return $gallery;
        });
    }
}
