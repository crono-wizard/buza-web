<?php

it('responds OK on /up in the management domain', function () {
    $this->get('http://'.config('buza.domains.gestion').'/up')
        ->assertOk()
        ->assertSeeText('OK');
});

it('does not expose /up on the public site', function () {
    $this->get('http://'.config('buza.domains.site').'/up')->assertNotFound();
});

it('does not start a session on /up', function () {
    $response = $this->get('http://'.config('buza.domains.gestion').'/up');

    expect($response->getCookie(config('session.cookie'), decrypt: false))->toBeNull();
});
