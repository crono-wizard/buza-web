<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Forced HTTPS (docs/arquitectura.md §10, §10.3).
 */

function bootAppServiceProviderAs(string $environment): void
{
    app()->detectEnvironment(fn () => $environment);
    (new AppServiceProvider(app()))->boot();
}

it('generates https URLs in production', function () {
    bootAppServiceProviderAs('production');

    expect(url('/x'))->toStartWith('https://')
        ->and(route('login'))->toBe('https://'.config('buza.domains.gestion').'/login');
});

it('keeps the request scheme outside production', function (string $environment) {
    bootAppServiceProviderAs($environment);

    expect(route('login'))->toBe('http://'.config('buza.domains.gestion').'/login');
})->with(['local', 'staging', 'testing']);

it('ignores forwarded headers from an untrusted client', function () {
    Route::domain(config('buza.domains.gestion'))->get('/eco', fn (Request $request) => [
        'ip' => $request->ip(),
        'secure' => $request->isSecure(),
    ]);

    $this->withHeaders([
        'X-Forwarded-For' => '203.0.113.9',
        'X-Forwarded-Proto' => 'https',
    ])->get(gestion('/eco'))->assertExactJson(['ip' => '127.0.0.1', 'secure' => false]);
});

it('redirects http to https in the htaccess before the front controller', function () {
    $htaccess = file_get_contents(public_path('.htaccess'));

    $redirect = strpos($htaccess, 'RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]');

    expect($redirect)->not->toBeFalse()
        ->and($redirect)->toBeLessThan(strpos($htaccess, 'RewriteRule ^ index.php [L]'))
        ->and($redirect)->toBeLessThan(strpos($htaccess, '# Redirect Trailing Slashes'))
        ->and($htaccess)->toContain('RewriteCond %{HTTPS} !=on')
        ->toContain('RewriteCond %{HTTP:X-Forwarded-Proto} !^https$ [NC]')
        ->toContain('RewriteCond %{HTTP_HOST} !(^|\.)localhost(:[0-9]+)?$ [NC]')
        ->toContain('RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/');
});
