<?php

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class LocalGalleryUploads
{
    public function __construct(private AgencyWorkspace $workspace, private LeadDirectory $directory, private AssetRegistrationRepository $registrations) {}

    public function upload(MemberContext $actor, string $gallery, UploadedFile $file, string $key): GalleryAsset
    {
        abort_unless(config('media.local_uploads.enabled'), 404);
        abort_if(config('tenancy.enabled') && ! MediaDatabase::tenantEnabled(), 503, 'Gallery tenant persistence must be activated before local uploads.');
        $path = null;
        try {
            return MediaDatabase::transaction(function () use ($actor, $gallery, $file, $key, &$path): GalleryAsset {
                $this->directory->profile($actor, true);
                abort_unless($this->workspace->allows($actor, 'agency.settings.update'), 403);
                $target = Gallery::query()->where('agency_id', $actor->agencyReference)->where('id', $gallery)->lockForUpdate()->firstOrFail();
                abort_if((bool) ($target->is_locked ?? false) && ! $this->workspace->isAdministrator($actor), 403, 'This gallery is locked. Only an agency administrator can access it.');
                abort_if(in_array($target->status, ['archived', 'deleted'], true), 409, 'Archived galleries cannot receive new photographs.');
                $checksum = hash_file('sha256', $file->getRealPath());
                $filename = mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255);
                $intent = $this->registrations->createOrReuseUploadIntent($actor->agencyReference, $gallery, $key, $filename, $file->getMimeType(), $file->getSize(), $checksum, $actor->principalReference);
                abort_unless($intent->original_filename === $filename && $intent->mime_type === $file->getMimeType() && (int) $intent->expected_byte_size === $file->getSize() && hash_equals(strtolower($intent->expected_checksum), $checksum), 409, 'This upload key already belongs to different photograph details.');
                if ($intent->status === 'registered' && $intent->gallery_asset_id) {
                    return GalleryAsset::query()->where('agency_id', $actor->agencyReference)->where('gallery_id', $gallery)->where('id', $intent->gallery_asset_id)->firstOrFail();
                }
                abort_if($intent->expires_at?->isPast(), 409, 'This upload intent has expired. Choose the file again.');
                $path = $file->storeAs('private-media/agencies/'.$actor->agencyReference.'/galleries/'.$gallery, (string) Str::uuid(), config('media.storage.private_disk', 'local'));
                abort_unless($path, 503, 'Private photograph storage is unavailable.');
                chmod(Storage::disk(config('media.storage.private_disk', 'local'))->path($path), 0600);

                return $this->registrations->finalizeDirectUpload($actor->agencyReference, $gallery, $intent->id, config('media.storage.private_disk', 'local'), $path, 'published');
            });
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk(config('media.storage.private_disk', 'local'))->delete($path);
            }
            throw $error;
        }
    }
}
