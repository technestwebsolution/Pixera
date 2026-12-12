<?php

use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
use App\Modules\IdentityAndOrganizations\Providers\IdentityServiceProvider;
use App\Modules\MediaAndGalleries\Providers\MediaServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use Laravel\Horizon\HorizonApplicationServiceProvider;

$providers = [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    MediaServiceProvider::class,
    FaceRecognitionServiceProvider::class,
];

// Horizon relies on PCNTL/POSIX (unavailable natively on Windows PHP); load only when installed.
if (class_exists(HorizonApplicationServiceProvider::class)) {
    $providers[] = HorizonServiceProvider::class;
}

return $providers;
