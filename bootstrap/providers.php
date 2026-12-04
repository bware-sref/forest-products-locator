<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\FilamentPanelProvider;
use App\Providers\FortifyServiceProvider;
use Aws\Laravel\AwsServiceProvider;

return [
    AppServiceProvider::class,
    FilamentPanelProvider::class,
    FortifyServiceProvider::class,
    AwsServiceProvider::class,
];
