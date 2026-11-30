<?php

function wwwUrl(string $path = '/'): string
{
    return 'http://www.'.config('buza.domains.site').$path;
}

it('redirects www to the bare site domain with 301', function () {
    $this->get(wwwUrl())
        ->assertStatus(301)
        ->assertRedirect('http://'.config('buza.domains.site').'/');
});

it('keeps path and query string when redirecting www', function () {
    $this->get(wwwUrl('/sucursales/padel?ref=ig&x=1'))
        ->assertStatus(301)
        ->assertRedirect('http://'.config('buza.domains.site').'/sucursales/padel?ref=ig&x=1');
});

it('keeps the https scheme when redirecting www', function () {
    $this->get('https://www.'.config('buza.domains.site').'/productos')
        ->assertStatus(301)
        ->assertRedirect('https://'.config('buza.domains.site').'/productos');
});

it('does not start a session on the www redirect', function () {
    $response = $this->get(wwwUrl('/productos'));

    expect($response->getCookie(config('session.cookie'), decrypt: false))->toBeNull();
});
