<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/_test/secure', fn (Request $request) => response()->json([
        'secure' => $request->isSecure(),
    ]));
});

afterEach(function () {
    TrustProxies::flushState();
});

function bootProviderWithProxies(?string $proxies): void
{
    config(['pushpilot.trusted_proxies' => $proxies]);
    (new AppServiceProvider(app()))->boot();
}

test('forwarded headers are ignored when no proxy is configured', function () {
    bootProviderWithProxies(null);

    $this->get('/_test/secure', ['X-Forwarded-Proto' => 'https'])
        ->assertJson(['secure' => false]);
});

test('a configured platform proxy makes forwarded https requests secure', function () {
    bootProviderWithProxies('*');

    $this->get('/_test/secure', ['X-Forwarded-Proto' => 'https'])
        ->assertJson(['secure' => true]);
});

test('only the listed proxy addresses are trusted', function () {
    bootProviderWithProxies('10.0.0.1, 10.0.0.2');

    $this->get('/_test/secure', ['X-Forwarded-Proto' => 'https'])
        ->assertJson(['secure' => false]);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
        ->get('/_test/secure', ['X-Forwarded-Proto' => 'https'])
        ->assertJson(['secure' => true]);
});
