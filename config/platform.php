<?php

return [
    'enabled' => (bool) env('PIXERA_PLATFORM_ENABLED', false),
    'provisioning_enabled' => (bool) env('PIXERA_PLATFORM_PROVISIONING_ENABLED', false),
    // No proof policy is approved merely by installing this source.
    'identity_policy' => env('PIXERA_PLATFORM_IDENTITY_POLICY', ''),
];
