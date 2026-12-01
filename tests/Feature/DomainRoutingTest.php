<?php

function siteUrl(string $path = '/'): string
{
    return 'http://'.config('buza.domains.site').$path;
}

function gestionUrl(string $path = '/'): string
{
    return 'http://'.config('buza.domains.gestion').$path;
}

it('serves the public site on the site domain', function () {
    $this->get(siteUrl())
        ->assertOk()
        ->assertSee('Próximamente')
        ->assertDontSee('noindex');
});

it('shows the coming soon page with logo, tagline and branches', function () {
    $this->get(siteUrl())
        ->assertOk()
        ->assertSeeInOrder(['Frozen yogurt griego', 'Próximamente', 'Sucursales', 'Pádel', 'Reforma'])
        ->assertSee('images/logo.webp', false)
        ->assertSee('images/logo.jpg', false)
        ->assertSee('alt="BUZA Greek Frozen Yogurt"', false)
        ->assertSee('favicon.ico', false)
        ->assertSee('apple-touch-icon.png', false);
});

it('does not load external fonts on the public site', function () {
    $this->get(siteUrl())
        ->assertDontSee('fonts.googleapis.com', false)
        ->assertDontSee('fonts.bunny.net', false)
        ->assertDontSee('fonts.gstatic.com', false);
});

it('ships the logo and icon files referenced by the page', function (string $path) {
    expect(public_path($path))->toBeFile()
        ->and(filesize(public_path($path)))->toBeGreaterThan(0);
})->with(['images/logo.jpg', 'images/logo.webp', 'favicon.ico', 'apple-touch-icon.png']);

it('serves the management app on the management domain', function () {
    $this->get(gestionUrl())->assertRedirect(gestionUrl('/login'));

    $this->get(gestionUrl('/login'))
        ->assertOk()
        ->assertSee('BUZA Gestión')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('returns 404 for an unknown host', function () {
    $this->get('http://otro.localhost/')->assertNotFound();
});

it('does not reference the management app from the public site', function () {
    $this->get(siteUrl())
        ->assertDontSee(config('buza.domains.gestion'))
        ->assertDontSee('gestion', false)
        ->assertDontSee('Gestión');
});

it('issues host-only session cookies', function (string $url) {
    $cookie = $this->get($url)->getCookie(config('session.cookie'), decrypt: false);

    expect($cookie)->not->toBeNull()
        ->and($cookie->getDomain())->toBeNull();
})->with([
    'site' => fn () => siteUrl(),
    'gestion' => fn () => gestionUrl(),
]);
