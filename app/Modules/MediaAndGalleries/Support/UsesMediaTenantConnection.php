<?php

namespace App\Modules\MediaAndGalleries\Support;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantResourceRoutes;

trait UsesMediaTenantConnection
{
    public function getConnectionName(): ?string
    {
        return MediaDatabase::tenantEnabled() ? MediaDatabase::connection()->getName() : parent::getConnectionName();
    }

    protected static function bootUsesMediaTenantConnection(): void
    {
        static::saved(function ($model): void {
            if (! MediaDatabase::tenantEnabled()) {
                return;
            }
            $mapping = match ($model->getTable()) {
                'galleries' => ['gallery', $model->id],
                'gallery_grants' => ['gallery_share', $model->share_reference],
                'storage_oauth_states' => ['drive_oauth', $model->state_hash],
                'storage_notification_channels' => ['drive_channel', $model->external_channel_id],
                'face_collections' => empty($model->external_collection_id) ? null : ['face_collection', $model->provider.'|'.$model->provider_account_namespace.'|'.$model->external_collection_id],
                default => null,
            };
            if ($mapping !== null && is_string($mapping[1]) && $mapping[1] !== '') {
                app(TenantResourceRoutes::class)->remember($mapping[0], $mapping[1], $model->agency_id);
            }
        });
    }
}
