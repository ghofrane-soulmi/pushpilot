<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Spec 9.1: Content-Security-Policy, X-Frame-Options, HSTS in production and
 * related headers on every response.
 *
 * Scripts run only from Pushpilot itself or with this request's nonce (the
 * inline dark-mode script). Live logs need the Reverb WebSocket origin, and
 * local development needs the Vite dev server while it is running.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('Content-Security-Policy', $this->policy($nonce));
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (app()->isProduction() && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        $devServer = $this->viteDevServer();
        $devSocket = $devServer === null ? null : preg_replace('#^http#', 'ws', $devServer);

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", $devServer],
            // Component libraries set style attributes; inline styles cannot run code.
            'style-src' => ["'self'", "'unsafe-inline'", $devServer],
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'", 'data:', $devServer],
            'connect-src' => ["'self'", ...$this->reverbOrigins(), $devServer, $devSocket],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        return implode('; ', array_map(
            fn (string $name, array $sources): string => $name.' '.implode(' ', array_filter($sources)),
            array_keys($directives),
            $directives,
        ));
    }

    /**
     * @return list<string>
     */
    private function reverbOrigins(): array
    {
        $host = config('pushpilot.reverb_client.host');

        if (! is_string($host) || preg_match('/^[A-Za-z0-9.\-]+$/', $host) !== 1) {
            return [];
        }

        $secure = config('pushpilot.reverb_client.scheme') === 'https';
        $configuredPort = config('pushpilot.reverb_client.port');
        $port = is_scalar($configuredPort) && ctype_digit((string) $configuredPort) ? (string) $configuredPort : ($secure ? '443' : '80');
        $hostPort = in_array($port, ['80', '443'], true) ? $host : "{$host}:{$port}";

        return [($secure ? 'wss://' : 'ws://').$hostPort];
    }

    private function viteDevServer(): ?string
    {
        $hot = public_path('hot');

        if (app()->isProduction() || ! is_file($hot)) {
            return null;
        }

        $url = trim((string) file_get_contents($hot));

        return preg_match('#^https?://[A-Za-z0-9.\-\[\]:]+$#', $url) === 1 ? $url : null;
    }
}
