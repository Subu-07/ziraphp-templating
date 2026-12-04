<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Tests;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\DebugExtension;
use ZiraPHP\Core\Application;
use ZiraPHP\Interfaces\Routing\RouterInterface;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;
use ZiraPHP\ServiceProvider\Config\Repository;
use ZiraPHP\Templating\Asset\Assets;
use ZiraPHP\Templating\Exception\ConfigurationException;
use ZiraPHP\Templating\TemplateRendererInterface;
use ZiraPHP\Templating\TemplatingServiceProvider;
use ZiraPHP\Templating\Tests\Fixtures\ShoutExtension;
use ZiraPHP\Templating\Tests\Fixtures\TempDirectory;
use ZiraPHP\Templating\TwigFactory;
use ZiraPHP\Templating\TwigRenderer;
use ZiraPHP\Templating\View;

final class TemplatingServiceProviderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = TempDirectory::create([
            'templates/home.html.twig' => '<a href="{{ path("home") }}">{{ title|shout|default("") }}</a>',
            'views/page.html.twig' => '{{ site }}',
        ]);
    }

    protected function tearDown(): void
    {
        TempDirectory::remove($this->directory);
    }

    public function testBindsTheTemplatingServices(): void
    {
        $application = new Application($this->directory);
        $application->getRouter()->get('/', 'handler')->name('home');
        $application->register(new TemplatingServiceProvider([
            'cache' => false,
            'extensions' => [ShoutExtension::class],
        ]));
        $application->boot();
        $container = $application->getContainer();

        $twig = $container->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);
        self::assertFalse($twig->isDebug());
        $renderer = $container->get(TemplateRendererInterface::class);
        self::assertInstanceOf(TwigRenderer::class, $renderer);
        self::assertSame($renderer, $container->get(TwigRenderer::class));
        self::assertSame($twig, $renderer->getEnvironment());
        self::assertInstanceOf(TwigFactory::class, $container->get(TwigFactory::class));
        self::assertInstanceOf(Assets::class, $container->get(Assets::class));

        $view = $container->get(View::class);
        self::assertInstanceOf(View::class, $view);
        self::assertSame('<a href="/">HI</a>', (string) $view->render('home.html.twig', ['title' => 'hi'])->getBody());
    }

    public function testReadsTheTemplatingConfiguration(): void
    {
        $application = new Application($this->directory, null, true);
        $application->getContainer()->set(ConfigInterface::class, new Repository([
            'templating' => [
                'paths' => ['views'],
                'cache' => 'var/twig',
                'debug' => null,
                'globals' => ['site' => 'Acme'],
                'assets' => ['base_url' => '/static'],
            ],
        ]));
        $application->register(new TemplatingServiceProvider());
        $container = $application->getContainer();

        $twig = $container->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);
        self::assertTrue($twig->isDebug());
        self::assertTrue($twig->hasExtension(DebugExtension::class));
        self::assertSame($this->directory . DIRECTORY_SEPARATOR . 'var/twig', $twig->getCache());
        self::assertSame('Acme', $twig->render('page.html.twig'));

        $assets = $container->get(Assets::class);
        self::assertInstanceOf(Assets::class, $assets);
        self::assertSame('/static/a.js', $assets->url('a.js'));
    }

    public function testConfiguredDebugWins(): void
    {
        $application = new Application($this->directory, null, true);
        $application->register(new TemplatingServiceProvider(['cache' => false, 'debug' => false]));

        $twig = $application->getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);
        self::assertFalse($twig->isDebug());
    }

    public function testWorksWithoutARouter(): void
    {
        $application = new Application($this->directory);
        $application->getContainer()->set(RouterInterface::class, new \stdClass());
        $application->register(new TemplatingServiceProvider(['cache' => false, 'paths' => ['views']]));

        $twig = $application->getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);
        self::assertSame('', $twig->render('page.html.twig', ['site' => '']));
    }

    public function testRejectsANonArrayConfiguration(): void
    {
        $application = new Application($this->directory);
        $application->getContainer()->set(ConfigInterface::class, new Repository(['templating' => 'twig']));
        $application->register(new TemplatingServiceProvider());

        $this->expectException(ConfigurationException::class);

        $application->getContainer()->get(Environment::class);
    }

    public function testRejectsInvalidExtensions(): void
    {
        foreach (['twig', [\stdClass::class], [5]] as $extensions) {
            $application = new Application($this->directory);
            $application->register(new TemplatingServiceProvider(['cache' => false, 'extensions' => $extensions]));

            try {
                $application->getContainer()->get(Environment::class);
                self::fail('Expected a ConfigurationException.');
            } catch (ConfigurationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAddsCommandsWhenTheConsoleIsInstalled(): void
    {
        $collection = new class () {
            /** @var list<string> */
            public array $added = [];

            public function add(string ...$commands): void
            {
                array_push($this->added, ...$commands);
            }
        };
        $application = new Application($this->directory);
        $application->getContainer()->set('ZiraPHP\\Console\\CommandCollection', $collection);
        $application->register(new TemplatingServiceProvider(['cache' => false]));

        $application->boot();

        self::assertSame(TemplatingServiceProvider::COMMANDS, $collection->added);
    }

    public function testIsDiscoverable(): void
    {
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../composer.json'), true);

        self::assertIsArray($composer);
        $extra = $composer['extra'] ?? null;
        self::assertIsArray($extra);
        $ziraphp = $extra['ziraphp'] ?? null;
        self::assertIsArray($ziraphp);
        self::assertSame([TemplatingServiceProvider::class], $ziraphp['providers'] ?? null);
    }
}
