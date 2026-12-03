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

    /*
    |--------------------------------------------------------------------------
    | Idle timeout (AUT-06)
    |--------------------------------------------------------------------------
    |
    | Minutes without requests before an authenticated session is closed.
    | SESSION_LIFETIME must be at least the largest of these values.
    |
    */

    'idle_timeout' => [
        'admin' => (int) env('BUZA_IDLE_ADMIN', 30),
        'staff' => (int) env('BUZA_IDLE_STAFF', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trusted devices (AUT-03, P-29)
    |--------------------------------------------------------------------------
    |
    | "Confiar en este dispositivo": after a valid two-factor code the browser
    | skips the challenge for this many days. The password is always required.
    |
    */

    'trusted_devices' => [
        'days' => 30,
        'cookie' => 'buza_trusted_device',
    ],

];
