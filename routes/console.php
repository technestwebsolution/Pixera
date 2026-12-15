<?php

use App\Modules\FaceRecognition\Services\DemoGalleryLifecycleService;
use App\Modules\IdentityAndOrganizations\Services\ProvisionRoleTemplates;
use App\Modules\MediaAndGalleries\Jobs\CleanupPrivateMediaJob;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\StorageSyncReconciliationService;
use App\Modules\MediaAndGalleries\Services\PhysicalFileCleanupService;
use App\Modules\MediaAndGalleries\Support\QueueRouting;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

if (config('queue.default') === 'redis' && app()->environment('production')) {
    Schedule::command('horizon:snapshot')->everyFiveMinutes();
}

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('identity:provision-role-templates {--agency=} {--upgrade-initial-admin}', function (ProvisionRoleTemplates $templates): int {
    if (app()->environment('production') || ! Str::isUuid($this->option('agency'))) {
        $this->error('Use an explicitly approved agency UUID in a controlled environment.');

        return 1;
    }
    $templates->execute($this->option('agency'), (bool) $this->option('upgrade-initial-admin'));
    $this->info('Templates preserved or provisioned. Only explicit initial-administrator upgrades add capabilities.');

    return 0;
})->purpose('Provision customizable role templates after operational approval');

Artisan::command('media:reconcile-drive', function (StorageSyncReconciliationService $reconciler): int {
    if (config('media.google_drive.enabled') !== true || config('media.google_drive.sync_enabled') !== true) {
        $this->info('Google Drive synchronization is disabled; skipping reconciliation.');

        return 0;
    }

    $summary = $reconciler->reconcile();
    $this->info(sprintf(
        'Reconciliation complete (changes=%d, inventories=%d, channels=%d, dispatched=%d).',
        $summary['changes_enqueued'],
        $summary['inventories_enqueued'],
        $summary['channels_renewed'],
        $summary['dispatched'],
    ));

    return 0;
})->purpose('Reconcile Google Drive connections, channels, and stalled work intents');

Artisan::command('media:cleanup-temp', function (PhysicalFileCleanupService $cleanup): int {
    $summary = $cleanup->runScheduledCleanup();
    $this->info(sprintf(
        'Cleanup verified (selfies=%d, uploads=%d, tempFiles=%d, orphanCache=%d).',
        $summary['selfies']['verified'],
        $summary['uploads']['verified'],
        $summary['expired_temp_files'],
        $summary['cache_reconciliation']['removed_orphan_files'],
    ));

    return 0;
})->purpose('Clean up expired private temporary media, abandoned uploads, and orphaned cache files');

Artisan::command('demo:prepare-gallery {--owner-email=} {--owner-name=Pixera Studio Owner} {--expiry-hours=36}', function (DemoGalleryLifecycleService $demo): int {
    $email = trim((string) $this->option('owner-email'));
    $name = trim((string) $this->option('owner-name'));
    $secretInput = trim((string) getenv('PIXERA_DEMO_OWNER_PASS'));

    if ($email === '' || $secretInput === '') {
        $this->error('Supply --owner-email and PIXERA_DEMO_OWNER_PASS in process environment without embedding credentials in source.');

        return 1;
    }

    $result = $demo->prepare(
        ownerEmail: $email,
        ownerName: $name !== '' ? $name : 'Pixera Studio Owner',
        ownerPassword: $secretInput,
        expiryHours: (int) $this->option('expiry-hours'),
    );

    $this->info(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Prepare isolated pixera_demo gallery, thumbnails, and bounded SightRadar index');

Artisan::command('face:prepare-sandbox-quota', function (DemoGalleryLifecycleService $demo): int {
    $demo->prepareSandboxQuota();
    $this->info('Monthly sandbox limits verified. Existing usage preserved.');

    return 0;
})->purpose('Prepare a missing sandbox quota without changing existing spending or limits');

Artisan::command('face:cleanup-sandbox', function (DemoGalleryLifecycleService $demo): int {
    $result = $demo->cleanupDisposableGallery('sandbox');
    $this->info(json_encode($result, JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Fence and reconcile only the owned disposable sandbox gallery');

Artisan::command('demo:cleanup-gallery', function (DemoGalleryLifecycleService $demo): int {
    $result = $demo->cleanupDemoGallery();
    $this->info(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Revoke demo guest grants and delete the disposable demo SightRadar collection');

Artisan::command('demo:verification-links {--email=}', function (): int {
    if (! app()->environment('demo')) {
        $this->error('This command runs only under --env=demo.');

        return 1;
    }

    $path = 'demo-state/local-outbox.json';
    if (! Storage::disk('local')->exists($path)) {
        $this->info('No local demo verification links captured yet.');

        return 0;
    }

    $entries = json_decode((string) Storage::disk('local')->get($path), true);
    if (! is_array($entries)) {
        $this->info('No valid local demo verification entries.');

        return 0;
    }

    $filter = strtolower(trim((string) $this->option('email')));
    if ($filter !== '') {
        $entries = array_values(array_filter($entries, static fn (mixed $row): bool => is_array($row) && strtolower((string) ($row['email'] ?? '')) === $filter));
    }

    $this->info(json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Display locally captured demo email verification links without sending external emails');

Artisan::command('identity:local-verification-links {--email=}', function (): int {
    if (! app()->environment('local')) {
        $this->error('This command runs only in local development environments.');

        return 1;
    }

    $path = 'local-state/local-outbox.json';
    if (! Storage::disk('local')->exists($path)) {
        $this->info('No local verification links captured yet.');

        return 0;
    }

    $entries = json_decode((string) Storage::disk('local')->get($path), true);
    if (! is_array($entries)) {
        $this->info('No valid local verification entries.');

        return 0;
    }

    $filter = strtolower(trim((string) $this->option('email')));
    if ($filter !== '') {
        $entries = array_values(array_filter($entries, static fn (mixed $row): bool => is_array($row) && strtolower((string) ($row['email'] ?? '')) === $filter));
    }

    $this->info(json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Display locally captured local-environment email verification links without sending external emails');

Schedule::command('media:reconcile-drive')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->when(static fn (): bool => config('media.google_drive.enabled') === true && config('media.google_drive.sync_enabled') === true);

Schedule::job(
    new CleanupPrivateMediaJob,
    QueueRouting::queueName('media_cleanup'),
    QueueRouting::connectionFor('media_cleanup'),
)
    ->hourly()
    ->withoutOverlapping(30);
