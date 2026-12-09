<?php

return [
    'settings_configuration_enabled' => (bool) env('PIXERA_SETTINGS_CONFIGURATION_ENABLED', false),
    'lifecycle_enabled' => (bool) env('PIXERA_IDENTITY_LIFECYCLE_ENABLED', false),
    'email_link_proof_approved' => (bool) env('PIXERA_EMAIL_LINK_PROOF_APPROVED', false),
    'demo_local_verification_enabled' => (bool) env('PIXERA_DEMO_LOCAL_VERIFICATION_ENABLED', false),
    'local_verification_capture_enabled' => (bool) env('PIXERA_LOCAL_VERIFICATION_CAPTURE_ENABLED', false),
    'smtp_sending_enabled' => (bool) env('PIXERA_SMTP_SENDING_ENABLED', false),
    'delivery_mode' => env('PIXERA_IDENTITY_DELIVERY_MODE', 'simulated'),
    'verification_minutes' => (int) env('PIXERA_EMAIL_VERIFICATION_MINUTES', 60),
    'administration_enabled' => (bool) env('PIXERA_ADMINISTRATION_ENABLED', false),
    'local_onboarding_enabled' => (bool) env('PIXERA_LOCAL_ONBOARDING_ENABLED', false),
    'invitation_hours' => (int) env('PIXERA_INVITATION_HOURS', 48),
    'logo_disk' => 'local',
    // Activate only after the exact database target and migrations are authorized.
    'runtime_enabled' => (bool) env('PIXERA_IDENTITY_RUNTIME_ENABLED', false),
    // Never applies outside the local environment; it never verifies an email address.
    'allow_unverified_local' => (bool) env('PIXERA_ALLOW_UNVERIFIED_LOCAL', false),
];
