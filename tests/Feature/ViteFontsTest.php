<?php

use App\Support\ViteFonts;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->publicPath = sys_get_temp_dir().'/pushpilot-fonts-'.uniqid();
    File::ensureDirectoryExists($this->publicPath.'/build');
    $this->vite = (new Vite)->useHotFile($this->publicPath.'/hot');
});

afterEach(function () {
    File::deleteDirectory($this->publicPath);
});

function writeFontsManifest(string $path, array $manifest): void
{
    file_put_contents($path, json_encode($manifest));
}

test('the built stylesheet and preloads are printed', function () {
    writeFontsManifest($this->publicPath.'/build/fonts-manifest.json', [
        'style' => ['file' => 'assets/fonts-abc.css'],
        'preloads' => [['file' => 'assets/sans-400.woff2', 'type' => 'font/woff2']],
    ]);

    $html = (string) (new ViteFonts($this->vite, $this->publicPath))->tags();

    expect($html)
        ->toContain('<link rel="preload" href="'.asset('build/assets/sans-400.woff2').'" as="font" type="font/woff2" crossorigin>')
        ->toContain('<link rel="stylesheet" href="'.asset('build/assets/fonts-abc.css').'">');
});

test('the dev server css is inlined with the csp nonce while vite runs hot', function () {
    file_put_contents($this->publicPath.'/hot', 'http://localhost:5173');
    $this->vite->useCspNonce('n0nce');
    writeFontsManifest($this->publicPath.'/fonts-manifest.dev.json', [
        'style' => ['inline' => '@font-face{font-family:"Sans"}'],
        'preloads' => [['url' => 'http://localhost:5173/sans.woff2', 'type' => 'font/woff2']],
    ]);

    $html = (string) (new ViteFonts($this->vite, $this->publicPath))->tags();

    expect($html)
        ->toContain('href="http://localhost:5173/sans.woff2"')
        ->toContain('<style nonce="n0nce">@font-face{font-family:"Sans"}</style>');
});

test('nothing is printed without a fonts manifest', function () {
    expect((string) (new ViteFonts($this->vite, $this->publicPath))->tags())->toBe('');
});

test('the @fonts directive no longer leaks into the page as text', function () {
    expect(Blade::compileString('@fonts'))->not->toContain('@fonts')
        ->and(Blade::compileString('@fonts'))->toContain(ViteFonts::class);
});
