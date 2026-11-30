<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Domains
    |--------------------------------------------------------------------------
    |
    | The public website and the management app live in the same Laravel
    | project and are separated by domain (see docs/arquitectura.md §4).
    |
    */

    'domains' => [
        'site' => env('SITE_DOMAIN', 'buza.localhost'),
        'gestion' => env('GESTION_DOMAIN', 'gestion.buza.localhost'),
    ],

];
