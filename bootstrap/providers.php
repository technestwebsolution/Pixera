<?php

use App\Modules\IdentityAndOrganizations\Providers\IdentityServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    HorizonServiceProvider::class,
];
