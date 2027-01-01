<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="referrer" content="no-referrer">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#281e1a">
        <meta name="description" content="Pixera — a considered workspace for your photography studio.">
        <meta name="pixera-local-galleries-enabled" content="{{ config('media.local_uploads.enabled') === true ? 'true' : 'false' }}">
        <meta name="pixera-storage-enabled" content="{{ config('media.google_drive.enabled') === true ? 'true' : 'false' }}">
        <meta name="pixera-pdf-import-enabled" content="{{ config('quotations.enabled') && app(\App\Modules\Finance\Services\QuotationPdf::class)->importsAvailable() ? 'true' : 'false' }}">
        <meta name="pixera-face-recognition-enabled" content="{{ config('face_recognition.enabled') === true ? 'true' : 'false' }}">
        <title>Pixera — Your studio, in focus</title>
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" type="image/png" sizes="512x512" href="/favicon.png">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <div id="app" data-runtime-enabled="{{ config('identity.runtime_enabled') ? 'true' : 'false' }}" data-platform-enabled="{{ config('platform.enabled') ? 'true' : 'false' }}" data-lifecycle-enabled="{{ config('identity.runtime_enabled') && config('identity.lifecycle_enabled') ? 'true' : 'false' }}" data-proof-approved="{{ config('identity.email_link_proof_approved') ? 'true' : 'false' }}" data-delivery-mode="{{ app(\App\Modules\IdentityAndOrganizations\Services\IdentityLifecycleGate::class)->smtpAllowed() ? 'smtp' : 'simulated' }}"{!! config('identity.settings_configuration_enabled') ? ' data-settings-configuration="true"' : '' !!}@if (config('workforce.enabled') && config('identity.settings_configuration_enabled')) data-attendance-preferences="true"@endif></div>
        <noscript>Enable JavaScript to use Pixera registration and sign-in.</noscript>
    </body>
</html>
