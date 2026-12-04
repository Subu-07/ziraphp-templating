<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Tests\Asset;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZiraPHP\Templating\Asset\Assets;
use ZiraPHP\Templating\Exception\ConfigurationException;
use ZiraPHP\Templating\Tests\Fixtures\TempDirectory;

final class AssetsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = TempDirectory::create();
    }

    protected function tearDown(): void
    {
        TempDirectory::remove($this->directory);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function plainUrls(): iterable
    {
        yield 'root' => ['/', 'app.js', '/app.js'];
        yield 'leading slash' => ['/', '/css/app.css', '/css/app.css'];
        yield 'base path' => ['/static/', 'app.js', '/static/app.js'];
        yield 'cdn' => ['https://cdn.example.com', 'img/logo.png', 'https://cdn.example.com/img/logo.png'];
        yield 'absolute url' => ['/static', 'https://example.com/a.js', 'https://example.com/a.js'];
        yield 'protocol relative' => ['/static', '//example.com/a.js', '//example.com/a.js'];
        yield 'data uri' => ['/static', 'data:image/png;base64,AA==', 'data:image/png;base64,AA=='];
    }

    #[DataProvider('plainUrls')]
    public function testBuildsUrls(string $baseUrl, string $path, string $expected): void
    {
        self::assertSame($expected, (new Assets($baseUrl))->url($path));
    }

    public function testAddsTheVersion(): void
    {
        $assets = new Assets('/', '1.2 beta');

        self::assertSame('/app.js?v=1.2%20beta', $assets->url('app.js'));
        self::assertSame('/app.js?x=1&v=1.2%20beta', $assets->url('app.js?x=1'));
        self::assertSame('/app.js', (new Assets('/', ''))->url('app.js'));
    }

    public function testReadsAWebpackManifest(): void
    {
        $manifest = $this->manifest(['app.js' => 'app.3f9c2a.js', '/css/app.css' => '/build/app.11aa.css']);
        $assets = new Assets('/build', 'v1', $manifest);

        self::assertSame('/build/app.3f9c2a.js', $assets->url('app.js'));
        self::assertSame('/build/app.3f9c2a.js', $assets->url('/app.js'));
        self::assertSame('/build/build/app.11aa.css', $assets->url('css/app.css'));
        self::assertSame('/build/other.js?v=v1', $assets->url('other.js'));
    }

    public function testReadsAViteManifest(): void
    {
        $manifest = $this->manifest([
            'resources/app.ts' => ['file' => 'assets/app-4ed993c7.js', 'isEntry' => true],
            'cdn.js' => 'https://cdn.example.com/cdn.js',
            'skipped' => ['css' => ['a.css']],
        ]);
        $assets = new Assets('/build/', null, $manifest);

        self::assertSame('/build/assets/app-4ed993c7.js', $assets->url('resources/app.ts'));
        self::assertSame('https://cdn.example.com/cdn.js', $assets->url('cdn.js'));
        self::assertSame('/build/skipped', $assets->url('skipped'));
    }

    public function testRejectsAMissingManifest(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('does not exist');

        (new Assets('/', null, $this->directory . '/missing.json'))->url('app.js');
    }

    public function testRejectsInvalidJson(): void
    {
        $path = $this->directory . '/manifest.json';
        file_put_contents($path, '{not json');

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('is not valid JSON');

        (new Assets('/', null, $path))->url('app.js');
    }

    public function testRejectsANonObjectManifest(): void
    {
        $path = $this->directory . '/manifest.json';
        file_put_contents($path, '"app.js"');

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('must be a JSON object');

        (new Assets('/', null, $path))->url('app.js');
    }

    /** @param array<string, mixed> $entries */
    private function manifest(array $entries): string
    {
        $path = $this->directory . '/manifest.json';
        file_put_contents($path, json_encode($entries, JSON_THROW_ON_ERROR));

        return $path;
    }
}
