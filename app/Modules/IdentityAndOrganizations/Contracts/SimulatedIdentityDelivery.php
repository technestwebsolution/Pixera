<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryReceipt;
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryRequest;

interface SimulatedIdentityDelivery
{
    public function dispatch(SimulatedDeliveryRequest $request): SimulatedDeliveryReceipt;
}
