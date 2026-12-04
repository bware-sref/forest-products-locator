<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use Aws\Laravel\AwsServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    AwsServiceProvider::class,
];
