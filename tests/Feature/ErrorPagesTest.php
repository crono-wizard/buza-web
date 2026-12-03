<?php

use Illuminate\Support\Facades\Route;

/*
 * Custom error pages (docs/arquitectura.md §10.1): Spanish, layout per domain,
 * strict CSP and never technical details.
 */

const ERROR_HEADINGS = [
    403 => 'Acceso no permitido',
    404 => 'Página no encontrada',
    419 => 'Tu sesión expiró',
    429 => 'Demasiados intentos',
    500 => 'Ocurrió un error',
    503 => 'Sitio en mantenimiento',
];

beforeEach(function () {
    config(['app.debug' => false]);

    foreach (['gestion', 'site'] as $domain) {
        Route::domain(config("buza.domains.{$domain}"))->group(function () {
            Route::get('/error/{code}', fn (int $code) => abort($code, 'detalle-secreto'));
            Route::get('/excepcion', fn () => throw new RuntimeException('detalle-secreto'));
        });
    }
});

function expectNoTechnicalDetails(string $html): void
{
    expect($html)->not->toContain('detalle-secreto')
        ->not->toContain('RuntimeException')
        ->not->toContain('Exception')
        ->not->toContain('Stack')
        ->not->toContain(base_path());
}

it('renders the management error pages with the management layout', function (int $code) {
    $response = $this->get(gestion("/error/{$code}"))->assertStatus($code);
    $html = $response->getContent();

    $response->assertSee(ERROR_HEADINGS[$code])
        ->assertSee('BUZA Gestión')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertDontSee('bg-buza-blue text-white')
        ->assertHeader('Content-Security-Policy');

    expect($response->headers->get('Content-Security-Policy'))->toContain("script-src 'self';");
    expectNoInlineCode($html);
    expectNoTechnicalDetails($html);
})->with(array_keys(ERROR_HEADINGS));

it('renders the site error pages with the site layout and no link to the management', function (int $code) {
    $response = $this->get(siteAddress("/error/{$code}"))->assertStatus($code);
    $html = $response->getContent();

    $response->assertSee(ERROR_HEADINGS[$code])
        ->assertSee('bg-buza-blue text-white')
        ->assertSee('images/logo.webp')
        ->assertSee('href="'.route('site.home').'"', false)
        ->assertDontSee('BUZA Gestión')
        ->assertHeader('Content-Security-Policy');

    expect($html)->not->toContain(config('buza.domains.gestion'))
        ->not->toContain('/login');
    expectNoInlineCode($html);
    expectNoTechnicalDetails($html);
})->with(array_keys(ERROR_HEADINGS));

it('offers to log in again when the management session expired', function () {
    $this->get(gestion('/error/419'))
        ->assertSee('href="'.route('login').'"', false)
        ->assertSee('Volver a iniciar sesión');
});

it('links back to the management home on other management errors', function () {
    $this->get(gestion('/error/403'))
        ->assertSee('href="'.route('gestion.home').'"', false)
        ->assertDontSee('Volver a iniciar sesión');
});

it('shows the generic lock message on 429', function (string $url) {
    $this->get($url)->assertStatus(429)->assertSee(__('auth.throttle'));
})->with([
    'gestion' => fn () => gestion('/error/429'),
    'site' => fn () => siteAddress('/error/429'),
]);

it('hides the details of an unhandled exception', function (string $url) {
    $response = $this->get($url)->assertStatus(500)->assertSee('Ocurrió un error');

    expectNoTechnicalDetails($response->getContent());
})->with([
    'gestion' => fn () => gestion('/excepcion'),
    'site' => fn () => siteAddress('/excepcion'),
]);

it('renders real 404s with the layout of their domain', function () {
    $this->get(gestion('/no-existe'))->assertNotFound()->assertSee('Página no encontrada')->assertSee('BUZA Gestión');
    $this->get(siteAddress('/no-existe'))->assertNotFound()->assertSee('Página no encontrada')->assertDontSee('BUZA Gestión');
});

it('uses the generic 4xx page for other client errors', function () {
    $response = $this->post(gestion('/robots.txt'))->assertStatus(405);

    $response->assertSee('No se pudo completar la solicitud')->assertSee('BUZA Gestión');
    expectNoInlineCode($response->getContent());
});

it('uses the site layout for unknown hosts', function () {
    $this->get('http://otro.example/no-existe')
        ->assertNotFound()
        ->assertSee('bg-buza-blue text-white')
        ->assertDontSee('BUZA Gestión');
});
