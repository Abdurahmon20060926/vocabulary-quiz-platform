<?php

test('guest token cookie is not secure for HTTP requests', function () {
    $response = $this->get('/')
        ->assertOk();

    $cookie = collect($response->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === 'guest_token');

    $this->assertNotNull($cookie);
    expect($cookie->isSecure())->toBeFalse();
});

test('guest token cookie is secure for HTTPS requests', function () {
    $response = $this->get('https://localhost/')
        ->assertOk();

    $cookie = collect($response->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === 'guest_token');

    $this->assertNotNull($cookie);
    expect($cookie->isSecure())->toBeTrue();
});
