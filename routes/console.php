<?php

use App\Modules\IdentityAndOrganizations\Services\ProvisionRoleTemplates;
use App\Modules\MediaAndGalleries\Jobs\CleanupPrivateMediaJob;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\StorageSyncReconciliationService;
use App\Modules\MediaAndGalleries\Services\PhysicalFileCleanupService;
use App\Modules\MediaAndGalleries\Support\QueueRouting;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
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
