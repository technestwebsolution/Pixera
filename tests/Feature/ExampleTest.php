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
        ->assertSee('<div id="app"></div>', false)
        ->assertSee('Pixera — Your studio, in focus')
        ->assertDontSee('localhost:5173')
        ->assertDontSee('laravel.com/docs');

    expect($response->headers->getCookies())->toBeEmpty();
});

test('the public frontend does not expose dashboard access or credential submission', function () {
    $this->get('/dashboard')->assertNotFound();
    $this->post('/')->assertMethodNotAllowed();
});
