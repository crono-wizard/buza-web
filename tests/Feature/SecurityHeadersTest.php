<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
 * Security headers, CSP and no-index (docs/arquitectura.md §10, §10.1).
 */

const EXPECTED_CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
    ."connect-src 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'";

function siteAddress(string $path = '/'): string
{
    return 'http://'.config('buza.domains.site').$path;
}

it('sends the security headers and the strict CSP', function (string $url) {
    $this->get($url)
        ->assertHeader('Content-Security-Policy', EXPECTED_CSP)
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
})->with([
    'site' => fn () => siteAddress(),
    'login' => fn () => gestion('/login'),
    'redirect to login' => fn () => gestion('/'),
    'health check' => fn () => gestion('/up'),
    'not found' => fn () => gestion('/no-existe'),
    'robots' => fn () => gestion('/robots.txt'),
]);

it('sends the headers on authenticated pages', function () {
    $this->actingAs(User::factory()->create())
        ->get(gestion('/'))
        ->assertOk()
        ->assertHeader('Content-Security-Policy', EXPECTED_CSP);
});

it('sends HSTS only over HTTPS', function () {
    $this->get(gestion('/login'))->assertHeaderMissing('Strict-Transport-Security');

    $this->get('https://'.config('buza.domains.gestion').'/login')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

it('keeps the CSP on error pages without debug', function () {
    config(['app.debug' => false]);
    Route::domain(config('buza.domains.gestion'))->get('/falla', fn () => throw new RuntimeException('x'));

    $this->get(gestion('/falla'))
        ->assertStatus(500)
        ->assertHeader('Content-Security-Policy', EXPECTED_CSP);
});

it('marks the management domain as noindex in production', function (string $path) {
    app()->detectEnvironment(fn () => 'production');

    $this->get(gestion($path))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
})->with(['/login', '/up', '/robots.txt', '/no-existe']);

it('lets the public site be indexed in production only', function () {
    app()->detectEnvironment(fn () => 'production');
    $this->get(siteAddress())->assertHeaderMissing('X-Robots-Tag');

    app()->detectEnvironment(fn () => 'staging');
    $this->get(siteAddress())->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('serves a robots.txt that blocks everything on the management domain', function () {
    app()->detectEnvironment(fn () => 'production');

    $response = $this->get(gestion('/robots.txt'))->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/plain')
        ->and($response->getContent())->toBe("User-agent: *\nDisallow: /\n");
});

it('serves the public robots.txt open in production and closed elsewhere', function () {
    app()->detectEnvironment(fn () => 'production');
    expect($this->get(siteAddress('/robots.txt'))->assertOk()->getContent())->toBe("User-agent: *\nDisallow:\n");

    app()->detectEnvironment(fn () => 'staging');
    expect($this->get(siteAddress('/robots.txt'))->getContent())->toBe("User-agent: *\nDisallow: /\n");
});

it('has no static robots.txt that Apache would serve on both domains', function () {
    expect(public_path('robots.txt'))->not->toBeFile();
});

it('has no inline scripts or style attributes in the rendered pages', function () {
    $pages = [
        $this->get(siteAddress())->getContent(),
        $this->get(gestion('/login'))->getContent(),
        $this->actingAs(User::factory()->create())->get(gestion('/'))->getContent(),
    ];

    foreach ($pages as $html) {
        expect($html)->not->toMatch('/<script(?![^>]*\bsrc=)(?![^>]*type="application\/json")[^>]*>/i')
            ->not->toMatch('/\sstyle=/i')
            ->not->toMatch('/\son[a-z]+=/i');
    }
});

it('omits the CSP only on the debug page of a server error', function () {
    config(['app.debug' => true]);
    Route::domain(config('buza.domains.gestion'))->get('/falla', fn () => throw new RuntimeException('x'));

    $this->get(gestion('/falla'))
        ->assertStatus(500)
        ->assertHeaderMissing('Content-Security-Policy')
        ->assertHeader('X-Frame-Options', 'DENY');

    $this->get(gestion('/no-existe'))->assertHeader('Content-Security-Policy', EXPECTED_CSP);
});
