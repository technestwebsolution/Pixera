<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\DTOs;

final readonly class PlatformContext
{
    public function __construct(public int $principal, public int $administrator)
    {
        if ($principal < 1 || $administrator < 1) {
            throw new \InvalidArgumentException('Invalid platform context.');
        }
    }
}
