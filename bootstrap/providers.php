<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\CourtIntegrationServiceProvider::class,
    App\Providers\EmploymentIntegrationServiceProvider::class,
    App\Providers\ShaffofIdIntegrationServiceProvider::class,
    Modules\Apartment\Providers\ApartmentServiceProvider::class,
    Modules\Water\Providers\WaterServiceProvider::class,
];
