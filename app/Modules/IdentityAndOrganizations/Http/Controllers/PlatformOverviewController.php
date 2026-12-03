<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Contracts\PlatformDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\PlatformRequest;
use App\Modules\IdentityAndOrganizations\Services\PlatformAdministration;

final class PlatformOverviewController
{
    public function dashboard(PlatformRequest $r, PlatformDirectory $repo): mixed
    {
        return response()->json(['data' => $repo->dashboard($r->attributes->get(PlatformContext::class))]);
    }

    public function audit(PlatformRequest $r, PlatformDirectory $repo): mixed
    {
        $page = $repo->audit($r->attributes->get(PlatformContext::class), $r->validated());
        $page->through(function ($row) {
            $row->changes = json_decode($row->changes, true, 512, JSON_THROW_ON_ERROR);

            return $row;
        });

        return response()->json($page);
    }

    public function settings(PlatformRequest $r, PlatformAdministration $s): mixed
    {
        return response()->json(['data' => $s->settings($r->attributes->get(PlatformContext::class))]);
    }

    public function saveSettings(PlatformRequest $r, PlatformAdministration $s): mixed
    {
        $s->saveSettings($r->attributes->get(PlatformContext::class), $r->validated());

        return response()->json(['message' => 'Platform settings saved.']);
    }
}
