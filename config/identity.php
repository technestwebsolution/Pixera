<?php

return [
    'administration_enabled' => (bool) env('PIXERA_ADMINISTRATION_ENABLED', false),
    'local_onboarding_enabled' => (bool) env('PIXERA_LOCAL_ONBOARDING_ENABLED', false),
    'invitation_hours' => (int) env('PIXERA_INVITATION_HOURS', 48),
    'logo_disk' => 'local',
    // Activate only after the exact database target and migrations are authorized.
    'runtime_enabled' => (bool) env('PIXERA_IDENTITY_RUNTIME_ENABLED', false),
    // Never applies outside the local environment; it never verifies an email address.
    'allow_unverified_local' => (bool) env('PIXERA_ALLOW_UNVERIFIED_LOCAL', false),
];
