<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\DTOs;

final readonly class SimulatedDeliveryReceipt
{
    public bool $simulated;

    public string $purpose;

    public string $agencyReference;

    public string $correlationReference;

    public function __construct(SimulatedDeliveryRequest $request)
    {
        $this->simulated = true;
        $this->purpose = $request->purpose;
        $this->agencyReference = $request->agencyReference;
        $this->correlationReference = $request->correlationReference;
    }
}
