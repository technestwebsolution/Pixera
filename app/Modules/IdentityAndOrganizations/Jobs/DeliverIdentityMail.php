<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Jobs;

use App\Modules\IdentityAndOrganizations\Services\LifecycleMailDelivery;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverIdentityMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public array $backoff = [30, 120];

    public function __construct(public readonly string $purpose, public readonly string $reference, public readonly string $fingerprint, #[\SensitiveParameter] private readonly string $token) {}

    public function handle(LifecycleMailDelivery $delivery): void
    {
        try {
            $delivery->deliver($this->purpose, $this->reference, $this->fingerprint, $this->token);
        } catch (\Throwable) {
            try {
                $delivery->markFailed($this->purpose, $this->reference, $this->fingerprint);
            } catch (\Throwable) {
            }
            throw new \RuntimeException('Identity mail processing failed.');
        }
    }

    public function failed(?\Throwable $failure): void
    {
        try {
            app(LifecycleMailDelivery::class)->markFailed($this->purpose, $this->reference, $this->fingerprint);
        } catch (\Throwable) {
        }
    }

    public function __debugInfo(): array
    {
        return ['purpose' => $this->purpose, 'reference' => $this->reference, 'token' => '[REDACTED]'];
    }
}
