<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Jobs;

use App\Modules\MediaAndGalleries\Services\PhysicalFileCleanupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class CleanupPrivateMediaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(
        public readonly ?string $agencyId = null,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 120];
    }

    public function handle(PhysicalFileCleanupService $cleanup): void
    {
        $cleanup->runScheduledCleanup($this->agencyId);
    }
}
