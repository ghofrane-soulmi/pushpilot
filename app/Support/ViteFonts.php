<?php

namespace App\Support;

use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;

/**
 * Backport of Laravel 13's @fonts directive for Laravel 12: prints the tags for
 * the fonts that laravel-vite-plugin self-hosts (see `fonts` in vite.config.ts).
 * Laravel 12 has no such directive and would print "@fonts" as text.
 */
final class ViteFonts
{
    public function __construct(
        private readonly Vite $vite,
        private readonly string $publicPath,
    ) {}

    public function tags(): HtmlString
    {
        $hot = $this->vite->isRunningHot();
        $manifest = $this->manifest($hot
            ? $this->publicPath.'/fonts-manifest.dev.json'
            : $this->publicPath.'/build/fonts-manifest.json');

        if ($manifest === null) {
            return new HtmlString('');
        }

        $tags = [];

        foreach ($this->list($manifest['preloads'] ?? null) as $preload) {
            $href = $hot ? ($preload['url'] ?? null) : $this->buildUrl($preload['file'] ?? null);

            if (is_string($href) && is_string($preload['type'] ?? null)) {
                $tags[] = sprintf(
                    '<link rel="preload" href="%s" as="font" type="%s" crossorigin>',
                    e($href),
                    e($preload['type']),
                );
            }
        }

        $style = is_array($manifest['style'] ?? null) ? $manifest['style'] : [];

        if ($hot && is_string($style['inline'] ?? null)) {
            $tags[] = sprintf('<style nonce="%s">%s</style>', e((string) $this->vite->cspNonce()), $style['inline']);
        } elseif (is_string($stylesheet = $this->buildUrl($style['file'] ?? null))) {
            $tags[] = sprintf('<link rel="stylesheet" href="%s">', e($stylesheet));
        }

        return new HtmlString(implode("\n", $tags));
    }

    /**
     * @return array<mixed>|null
     */
    private function manifest(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $manifest = json_decode((string) file_get_contents($path), true);

        return is_array($manifest) ? $manifest : null;
    }

    /**
     * @return list<array<mixed>>
     */
    private function list(mixed $items): array
    {
        return is_array($items) ? array_values(array_filter($items, is_array(...))) : [];
    }

    private function buildUrl(mixed $file): ?string
    {
        return is_string($file) && $file !== '' ? asset('build/'.ltrim($file, '/')) : null;
    }
}
