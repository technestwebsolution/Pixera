<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\Contracts\SimulatedIdentityDelivery;
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryReceipt;
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryRequest;

final class SimulateIdentityDelivery implements SimulatedIdentityDelivery
{
    public function dispatch(SimulatedDeliveryRequest $request): SimulatedDeliveryReceipt
    {
        return new SimulatedDeliveryReceipt($request);
    }
}
