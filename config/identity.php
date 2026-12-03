<?php

return [
    // Activate only after the exact database target and migrations are authorized.
    'runtime_enabled' => (bool) env('PIXERA_IDENTITY_RUNTIME_ENABLED', false),
    // Never applies outside the local environment; it never verifies an email address.
    'allow_unverified_local' => (bool) env('PIXERA_ALLOW_UNVERIFIED_LOCAL', false),
];
