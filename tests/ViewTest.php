<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Templating\Exception\TemplatingException;
use ZiraPHP\Templating\TemplateRendererInterface;
use ZiraPHP\Templating\TwigRenderer;
use ZiraPHP\Templating\View;

final class ViewTest extends TestCase
{
    private Responder $responder;

    protected function setUp(): void
    {
        $factory = new Psr17Factory();
        $this->responder = new Responder($factory, $factory);
    }

    private function view(): View
    {
        return new View(new TwigRenderer(new Environment(new ArrayLoader([
            'hello.html.twig' => 'Hello {{ name }}!',
            'page.html.twig' => 'Page {% block items %}<li>{{ item }}</li>{% endblock %}',
        ]))), $this->responder);
    }

    public function testRendersAnHtmlResponse(): void
    {
        $response = $this->view()->render('hello.html.twig', ['name' => 'Ada']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Hello Ada!', (string) $response->getBody());
        self::assertStringStartsWith('text/html', $response->getHeaderLine('Content-Type'));
    }

    public function testSetsTheStatusAndHeaders(): void
    {
        $response = $this->view()->render('hello.html.twig', ['name' => 'Ada'], 404, ['X-Page' => 'missing']);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('missing', $response->getHeaderLine('X-Page'));
    }

    public function testRendersABlockResponse(): void
    {
        $response = $this->view()->renderBlock('page.html.twig', 'items', ['item' => 'One'], 201);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('<li>One</li>', (string) $response->getBody());
    }

    public function testRenderBlockNeedsTwig(): void
    {
        $renderer = new class () implements TemplateRendererInterface {
            public function render(string $name, array $context = []): string
            {
                return $name;
            }

            public function exists(string $name): bool
            {
                return true;
            }
        };
        $view = new View($renderer, $this->responder);

        self::assertSame('home', $view->fetch('home'));
        $this->expectException(TemplatingException::class);

        $view->renderBlock('home', 'body');
    }

    public function testFetchesAString(): void
    {
        self::assertSame('Hello Ada!', $this->view()->fetch('hello.html.twig', ['name' => 'Ada']));
    }

    public function testChecksWhetherATemplateExists(): void
    {
        self::assertTrue($this->view()->exists('hello.html.twig'));
        self::assertFalse($this->view()->exists('nope.html.twig'));
    }
}
