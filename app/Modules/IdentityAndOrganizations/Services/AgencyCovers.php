<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencySettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

final class AgencyCovers
{
    public function __construct(private readonly SettingsWrites $writes, private readonly AgencyAudit $audit) {}

    public static function safePath(string $agency, ?string $path): bool
    {
        return is_string($path) && preg_match('~\Aagencies/'.preg_quote($agency, '~').'/covers/[a-zA-Z0-9]+\.(png|jpg|jpeg|webp)\z~D', $path) === 1;
    }

    public static function url(AgencySettings $settings): ?string
    {
        return self::safePath($settings->agency_id, $settings->cover_path)
            ? '/api/v1/settings/studio/cover?'.http_build_query(['agency' => $settings->agency_id, 'v' => hash('sha256', $settings->cover_path)]) : null;
    }

    public function change(MemberContext $actor, int $expected, ?UploadedFile $file): AgencySettings
    {
        $new = null;
        $old = null;
        try {
            $settings = $this->writes->agency($actor, function () use ($actor, $expected, $file, &$new, &$old): AgencySettings {
                $settings = AgencySettings::where('agency_id', $actor->agencyReference)->first();
                $this->writes->checkRevision($settings, $expected);
                $settings ??= new AgencySettings;
                $old = $settings->cover_path;
                if ($file !== null) {
                    $new = $file->store('agencies/'.$actor->agencyReference.'/covers', ['disk' => config('identity.logo_disk')]);
                    if (! self::safePath($actor->agencyReference, $new)) {
                        throw new \RuntimeException('Cover storage failed.');
                    }
                }
                $settings->forceFill(['agency_id' => $actor->agencyReference, 'cover_path' => $new, 'revision' => ($settings->revision ?? 0) + 1])->save();
                $this->audit->record($actor, $file === null ? 'agency.cover_removed' : 'agency.cover_updated', 'agency', $actor->agencyReference);

                return $settings;
            });
        } catch (\Throwable $failure) {
            $this->cleanup($actor->agencyReference, $new);
            throw $failure;
        }
        if ($old !== $new) {
            $this->cleanup($actor->agencyReference, $old);
        }

        return $settings;
    }

    private function cleanup(string $agency, ?string $path): void
    {
        if (! self::safePath($agency, $path)) {
            return;
        }
        try {
            if (! Storage::disk(config('identity.logo_disk'))->delete($path)) {
                Log::warning('Studio cover cleanup requires retry.');
            }
        } catch (\Throwable) {
            Log::warning('Studio cover cleanup requires retry.');
        }
    }
}
