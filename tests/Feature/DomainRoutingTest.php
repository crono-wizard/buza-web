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
        ->assertSee('Sitio público')
        ->assertDontSee('noindex');
});

it('serves the management app on the management domain', function () {
    $this->get(gestionUrl())
        ->assertOk()
        ->assertSee('Aplicación de gestión')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('returns 404 for an unknown host', function () {
    $this->get('http://otro.localhost/')->assertNotFound();
});

it('does not reference the management domain from the public site', function () {
    $this->get(siteUrl())
        ->assertDontSee(config('buza.domains.gestion'));
});

it('issues host-only session cookies', function (string $url) {
    $cookie = $this->get($url)->getCookie(config('session.cookie'), decrypt: false);

    expect($cookie)->not->toBeNull()
        ->and($cookie->getDomain())->toBeNull();
})->with([
    'site' => fn () => siteUrl(),
    'gestion' => fn () => gestionUrl(),
]);
