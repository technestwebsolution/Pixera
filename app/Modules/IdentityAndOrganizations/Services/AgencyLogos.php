<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

final class AgencyLogos
{
    public function __construct(private readonly AgencyAdministration $administration, private readonly AgencyAudit $audit) {}

    /** Versioned, context-bound private URL; serving still requires current authorization. */
    public static function url(Agency $agency): ?string
    {
        if (! $agency->logo_path) {
            return null;
        }

        return '/api/v1/agency/logo?'.http_build_query(['agency' => $agency->id, 'v' => hash('sha256', $agency->logo_path)]);
    }

    public function safePath(string $agency, ?string $path): bool
    {
        return is_string($path) && preg_match('~\Aagencies/'.preg_quote($agency, '~').'/logos/[a-zA-Z0-9]+\.(png|jpg|jpeg|webp)\z~D', $path) === 1;
    }

    public function change(MemberContext $actor, ?UploadedFile $file): void
    {
        $disk = Storage::disk(config('identity.logo_disk', 'local'));
        $new = null;
        $old = null;
        try {
            $this->administration->mutate($actor, 'agency.settings.update', function () use ($actor, $file, &$new, &$old): void {
                $agency = Agency::whereKey($actor->agencyReference)->firstOrFail();
                $old = $agency->logo_path;
                if ($file !== null) {
                    $new = $file->store('agencies/'.$agency->id.'/logos', ['disk' => config('identity.logo_disk', 'local')]);
                    if (! is_string($new) || ! $this->safePath($agency->id, $new)) {
                        throw new \RuntimeException('Logo storage failed.');
                    }
                }
                $agency->forceFill(['logo_path' => $new])->save();
                $this->audit->record($actor, $file === null ? 'agency.logo_removed' : 'agency.logo_updated', 'agency', $agency->id);
            });
        } catch (\Throwable $failure) {
            try {
                if ($this->safePath($actor->agencyReference, $new)) {
                    $disk->delete($new);
                }
            } catch (\Throwable) {
                Log::warning('Failed logo upload requires orphan cleanup.');
            }
            throw $failure;
        }
        if ($old !== $new && $this->safePath($actor->agencyReference, $old)) {
            try {
                if (! $disk->delete($old)) {
                    Log::warning('Agency logo cleanup requires retry.');
                }
            } catch (\Throwable) {
                Log::warning('Agency logo cleanup requires retry.');
            }
        }
    }
}
