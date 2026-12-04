<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use ZiraPHP\Core\Routing\Router;
use ZiraPHP\Templating\Asset\Assets;
use ZiraPHP\Templating\Exception\ConfigurationException;
use ZiraPHP\Templating\Twig\ZiraExtension;

final class ZiraExtensionTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $this->router = new Router();
        $this->router->get('/posts/{id}', 'handler')->name('posts.show');
        $this->router->get('/', 'handler')->name('home');
    }

    public function testGeneratesPathsAndUrls(): void
    {
        $extension = new ZiraExtension($this->router, new Assets('/static', '7'), 'https://example.com/');

        self::assertSame('/posts/5', $extension->path('posts.show', ['id' => 5]));
        self::assertSame('https://example.com/posts/5', $extension->url('posts.show', ['id' => 5]));
        self::assertSame('https://example.com/', $extension->url('home'));
    }

    public function testRegistersTwigFunctions(): void
    {
        $twig = new Environment(new ArrayLoader([
            'page' => '{{ path("posts.show", {id: 3}) }}|{{ url("home") }}|{{ asset("app.js") }}',
        ]));
        $twig->addExtension(new ZiraExtension($this->router, new Assets('/static', '7'), 'https://example.com'));

        self::assertSame('/posts/3|https://example.com/|/static/app.js?v=7', $twig->render('page'));
    }

    public function testPathNeedsARouter(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('need a router');

        (new ZiraExtension())->path('home');
    }

    public function testUrlNeedsABaseUrl(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('base_url');

        (new ZiraExtension($this->router))->url('home');
    }

    public function testErrorsSurfaceInTemplates(): void
    {
        $twig = new Environment(new ArrayLoader(['page' => '{{ path("home") }}']));
        $twig->addExtension(new ZiraExtension());

        $this->expectException(RuntimeError::class);

        $twig->render('page');
    }

    public function testAssetsWorkWithoutARouter(): void
    {
        $twig = new Environment(new ArrayLoader(['page' => '{{ asset("/img/a.png") }}']));
        $twig->addExtension(new ZiraExtension());

        self::assertSame('/img/a.png', $twig->render('page'));
    }
}
