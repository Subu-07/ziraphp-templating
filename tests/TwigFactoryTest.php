<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Extension\DebugExtension;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use ZiraPHP\Core\Routing\Router;
use ZiraPHP\Templating\Exception\ConfigurationException;
use ZiraPHP\Templating\Tests\Fixtures\TempDirectory;
use ZiraPHP\Templating\Twig\ZiraExtension;
use ZiraPHP\Templating\TwigFactory;

final class TwigFactoryTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = TempDirectory::create([
            'templates/home.html.twig' => 'Home {{ app_name }}',
            'templates/strict.html.twig' => '{{ missing }}',
            'templates/escape.html.twig' => '{{ html }}',
            'admin/home.html.twig' => 'Admin',
        ]);
    }

    protected function tearDown(): void
    {
        TempDirectory::remove($this->directory);
    }

    public function testUsesDefaults(): void
    {
        $factory = new TwigFactory($this->directory);
        $twig = $factory->create(['cache' => false]);

        self::assertFalse($twig->isDebug());
        self::assertFalse($twig->isStrictVariables());
        self::assertFalse($twig->isAutoReload());
        self::assertSame('UTF-8', $twig->getCharset());
        self::assertTrue($twig->hasExtension(ZiraExtension::class));
        self::assertFalse($twig->hasExtension(DebugExtension::class));
        self::assertSame('Home ', $twig->render('home.html.twig'));
        self::assertSame('&lt;b&gt;', $twig->render('escape.html.twig', ['html' => '<b>']));
        self::assertSame(
            $this->directory . DIRECTORY_SEPARATOR . 'var/cache/twig',
            $factory->cache([]),
        );
    }

    public function testDebugEnablesDumpStrictVariablesAndReloading(): void
    {
        $twig = (new TwigFactory($this->directory))->create(['debug' => true, 'cache' => false]);

        self::assertTrue($twig->isDebug());
        self::assertTrue($twig->isStrictVariables());
        self::assertTrue($twig->isAutoReload());
        self::assertTrue($twig->hasExtension(DebugExtension::class));

        $this->expectException(RuntimeError::class);
        $twig->render('strict.html.twig');
    }

    public function testExplicitSettingsOverrideDebug(): void
    {
        $twig = (new TwigFactory($this->directory))->create([
            'debug' => true,
            'strict_variables' => false,
            'auto_reload' => false,
            'autoescape' => false,
            'charset' => 'ISO-8859-1',
            'cache' => false,
        ]);

        self::assertFalse($twig->isStrictVariables());
        self::assertFalse($twig->isAutoReload());
        self::assertSame('ISO-8859-1', $twig->getCharset());
        self::assertSame('<b>', $twig->render('escape.html.twig', ['html' => '<b>']));
    }

    public function testRegistersNamespacedPaths(): void
    {
        $loader = (new TwigFactory($this->directory))->loader([
            'paths' => ['templates', 'admin' => 'admin', '' => [$this->directory . '/admin']],
        ]);

        self::assertSame(
            [$this->directory . DIRECTORY_SEPARATOR . 'templates', $this->directory . '/admin'],
            $loader->getPaths(),
        );
        self::assertSame([$this->directory . DIRECTORY_SEPARATOR . 'admin'], $loader->getPaths('admin'));
        self::assertTrue($loader->exists('@admin/home.html.twig'));
        self::assertSame([FilesystemLoader::MAIN_NAMESPACE, 'admin'], $loader->getNamespaces());
    }

    public function testAcceptsASinglePath(): void
    {
        $loader = (new TwigFactory())->loader(['paths' => $this->directory . '/admin']);

        self::assertSame([$this->directory . '/admin'], $loader->getPaths());
    }

    public function testAddsGlobalsAndExtensions(): void
    {
        $extension = new class () extends AbstractExtension {
            public function getFilters(): array
            {
                return [new TwigFilter('shout', static fn (string $value): string => strtoupper($value))];
            }
        };
        $twig = (new TwigFactory($this->directory))->create(
            ['cache' => false, 'globals' => ['app_name' => 'acme']],
            null,
            [$extension],
        );

        self::assertSame('Home acme', $twig->render('home.html.twig'));
        self::assertSame('ACME', $twig->createTemplate('{{ app_name|shout }}')->render());
    }

    public function testPassesTheRouterAndAssetsToTheExtension(): void
    {
        $router = new Router();
        $router->get('/about', 'handler')->name('about');
        $twig = (new TwigFactory($this->directory))->create([
            'cache' => false,
            'base_url' => 'https://example.com',
            'assets' => ['base_url' => '/static', 'version' => '9'],
        ], $router);

        self::assertSame(
            '/about https://example.com/about /static/a.css?v=9',
            $twig->createTemplate('{{ path("about") }} {{ url("about") }} {{ asset("a.css") }}')->render(),
        );
    }

    public function testResolvesTheCacheAndManifest(): void
    {
        $factory = new TwigFactory($this->directory);
        $absolute = DIRECTORY_SEPARATOR === '\\' ? 'C:\\cache' : '/var/cache';

        self::assertFalse($factory->cache(['cache' => false]));
        self::assertFalse($factory->cache(['cache' => null]));
        self::assertSame($absolute, $factory->cache(['cache' => $absolute]));
        self::assertSame($this->directory . DIRECTORY_SEPARATOR . 'tmp', $factory->cache(['cache' => 'tmp']));
        self::assertSame('tmp', (new TwigFactory())->cache(['cache' => 'tmp']));

        file_put_contents($this->directory . '/manifest.json', '{"app.js": "app.1.js"}');
        self::assertSame('/app.1.js', $factory->assets(['assets' => ['manifest' => 'manifest.json']])->url('app.js'));

        $twig = $factory->create(['cache' => 'tmp']);
        self::assertSame($this->directory . DIRECTORY_SEPARATOR . 'tmp', $twig->getCache());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidConfigurations(): iterable
    {
        yield 'paths type' => [['paths' => 5], '"paths"'];
        yield 'empty path' => [['paths' => ['']], 'directory names'];
        yield 'path type' => [['paths' => [['admin' => 5]]], 'directory names'];
        yield 'missing directory' => [['paths' => ['nowhere']], 'does not exist'];
        yield 'cache type' => [['cache' => true], '"cache"'];
        yield 'empty cache' => [['cache' => ''], '"cache"'];
        yield 'debug type' => [['debug' => 'yes'], '"debug" must be true or false'];
        yield 'strict type' => [['strict_variables' => 1], '"strict_variables"'];
        yield 'autoescape' => [['autoescape' => true], '"autoescape"'];
        yield 'empty autoescape' => [['autoescape' => ''], '"autoescape"'];
        yield 'charset' => [['charset' => 5], '"charset" must be a string'];
        yield 'globals' => [['globals' => 'x'], '"globals"'];
        yield 'assets' => [['assets' => 'x'], '"assets" must be an array'];
        yield 'asset version' => [['assets' => ['version' => 2]], '"version" must be a string'];
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('invalidConfigurations')]
    public function testRejectsInvalidConfiguration(array $config, string $message): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($message);

        (new TwigFactory($this->directory))->create($config + ['cache' => false]);
    }
}
