<?php

use App\Modules\IdentityAndOrganizations\Services\ProvisionRoleTemplates;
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
