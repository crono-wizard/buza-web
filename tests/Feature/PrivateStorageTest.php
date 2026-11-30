<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

it('does not register routes that serve the private local disk', function () {
    expect(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse();
});

it('does not expose private files over HTTP on any host', function (string $host) {
    Storage::fake('local');
    Storage::disk('local')->put('secret.txt', 'privado');

    $this->get("http://{$host}/storage/secret.txt")->assertNotFound();
})->with([
    'site' => fn () => config('buza.domains.site'),
    'gestion' => fn () => config('buza.domains.gestion'),
    'unknown host' => 'otro.localhost',
]);
