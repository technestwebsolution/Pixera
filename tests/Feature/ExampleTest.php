<?php

use Illuminate\Support\Facades\DB;

test('the public Pixera entry renders without a session or database query', function () {
    config(['session.driver' => 'database']);
    DB::connection()->beforeExecuting(function (): never {
        throw new RuntimeException('The public frontend must not execute database queries.');
    });
    $this->withoutVite();

    $response = $this->get('/');

    $response->assertOk()
        ->assertViewIs('app')
        ->assertSee('<div id="app" data-runtime-enabled="false" data-platform-enabled="false" data-lifecycle-enabled="false" data-proof-approved="false" data-delivery-mode="simulated"></div>', false)
        ->assertSee('Pixera — Your studio, in focus')
        ->assertSee('<link rel="icon" href="/favicon.ico" sizes="any">', false)
        ->assertSee('<link rel="icon" type="image/png" sizes="512x512" href="/favicon.png">', false)
        ->assertSee('<link rel="apple-touch-icon" href="/apple-touch-icon.png">', false)
        ->assertDontSee('localhost:5173')
        ->assertDontSee('laravel.com/docs');

    expect($response->headers->getCookies())->toBeEmpty();
});

test('the public frontend does not expose dashboard access or credential submission', function () {
    $this->get('/dashboard')->assertNotFound();
    $this->post('/')->assertMethodNotAllowed();
});

test('identity APIs stay unavailable before explicit database activation', function () {
    $this->getJson('/api/v1/me')->assertNotFound();
    $this->postJson('/api/v1/auth/register', [])->assertNotFound();
});
