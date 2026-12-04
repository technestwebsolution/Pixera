<?php

use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
use App\Modules\IdentityAndOrganizations\Providers\IdentityServiceProvider;
use App\Modules\MediaAndGalleries\Providers\MediaServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    MediaServiceProvider::class,
    FaceRecognitionServiceProvider::class,
];
