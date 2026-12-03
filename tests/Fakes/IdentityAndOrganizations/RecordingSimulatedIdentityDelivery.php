<?php

declare(strict_types=1);

namespace Tests\Fakes\IdentityAndOrganizations;

use App\Modules\IdentityAndOrganizations\Contracts\SimulatedIdentityDelivery;
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryReceipt;
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryRequest;

final class RecordingSimulatedIdentityDelivery implements SimulatedIdentityDelivery
{
    /** @var list<SimulatedDeliveryRequest> */
    public array $requests = [];

    public function dispatch(SimulatedDeliveryRequest $request): SimulatedDeliveryReceipt
    {
        $this->requests[] = $request;

        return new SimulatedDeliveryReceipt($request);
    }
}
