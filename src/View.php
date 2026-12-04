<?php

declare(strict_types=1);

namespace ZiraPHP\Templating;

use Psr\Http\Message\ResponseInterface;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Templating\Exception\TemplatingException;

/**
 * Renders templates into HTML responses. Inject it into handlers:
 *
 *     final class HomeController
 *     {
 *         public function __construct(private readonly View $view) {}
 *
 *         public function __invoke(): ResponseInterface
 *         {
 *             return $this->view->render('home.html.twig', ['name' => 'Ada']);
 *         }
 *     }
 */
final class View
{
    public function __construct(
        private readonly TemplateRendererInterface $renderer,
        private readonly Responder $responder,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, string|list<string>> $headers
     */
    public function render(string $name, array $context = [], int $status = 200, array $headers = []): ResponseInterface
    {
        return $this->responder->html($this->renderer->render($name, $context), $status, $headers);
    }

    /**
     * Render one block as the response body (Twig only).
     *
     * @param array<string, mixed> $context
     * @param array<string, string|list<string>> $headers
     */
    public function renderBlock(
        string $name,
        string $block,
        array $context = [],
        int $status = 200,
        array $headers = [],
    ): ResponseInterface {
        $html = $this->renderer instanceof TwigRenderer
            ? $this->renderer->renderBlock($name, $block, $context)
            : throw new TemplatingException('Rendering a block needs the Twig renderer.');

        return $this->responder->html($html, $status, $headers);
    }

    /**
     * Render to a string.
     *
     * @param array<string, mixed> $context
     */
    public function fetch(string $name, array $context = []): string
    {
        return $this->renderer->render($name, $context);
    }

    public function exists(string $name): bool
    {
        return $this->renderer->exists($name);
    }
}
