<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\FilamentPanelProvider;
use Aws\Laravel\AwsServiceProvider;

return [
    AppServiceProvider::class,
    FilamentPanelProvider::class,
    AwsServiceProvider::class,
];
