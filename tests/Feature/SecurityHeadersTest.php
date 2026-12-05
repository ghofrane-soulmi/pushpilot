<?php

use App\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    User::factory()->create();
});

function cspOf(TestResponse $response): string
{
    return (string) $response->headers->get('Content-Security-Policy');
}

it('sends the security headers on pages, JSON and webhooks', function (string $method, string $uri) {
    $response = $this->call($method, $uri);

    expect($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and(cspOf($response))->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'");
})->with([
    'login page' => ['GET', '/login'],
    'webhook' => ['POST', '/webhooks/github/unknown'],
]);

it('only allows scripts from Pushpilot or with the request nonce', function () {
    $response = $this->get('/login');
    $csp = cspOf($response);

    preg_match("/'nonce-([^']+)'/", $csp, $match);

    expect($match[1] ?? null)->not->toBeNull()
        ->and($csp)->not->toMatch("/script-src[^;]*'unsafe-inline'/")
        ->and($csp)->not->toMatch("/script-src[^;]*'unsafe-eval'/")
        ->and($response->getContent())->toContain('<script nonce="'.$match[1].'">');
});

it('uses a fresh nonce for every request', function () {
    preg_match("/'nonce-([^']+)'/", cspOf($this->get('/login')), $first);
    preg_match("/'nonce-([^']+)'/", cspOf($this->get('/login')), $second);

    expect($first[1])->not->toBe($second[1]);
});

it('allows the Reverb WebSocket for live logs', function () {
    config(['pushpilot.reverb_client' => ['host' => 'pushpilot.example.com', 'port' => '443', 'scheme' => 'https']]);

    expect(cspOf($this->get('/login')))->toMatch('#connect-src [^;]*wss://pushpilot\.example\.com#');
});

it('ignores an unsafe Reverb host instead of widening the policy', function () {
    config(['pushpilot.reverb_client' => ['host' => '* data:', 'port' => '80', 'scheme' => 'http']]);

    expect(cspOf($this->get('/login')))->not->toContain('* data:');
});

it('sends HSTS only in production over HTTPS', function () {
    expect($this->get('/login')->headers->has('Strict-Transport-Security'))->toBeFalse();

    app()->detectEnvironment(fn () => 'production');

    $response = $this->get('https://localhost/login');

    expect($response->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000; includeSubDomains');
});

it('allows the Vite dev server only outside production', function () {
    $hot = public_path('hot');
    file_put_contents($hot, 'http://localhost:5173');

    try {
        expect(cspOf($this->get('/login')))->toContain('http://localhost:5173')->toContain('ws://localhost:5173');

        app()->detectEnvironment(fn () => 'production');

        expect(cspOf($this->get('/login')))->not->toContain('localhost:5173');
    } finally {
        @unlink($hot);
    }
})->skip(fn () => file_exists(public_path('hot')), 'A Vite dev server is running.');
