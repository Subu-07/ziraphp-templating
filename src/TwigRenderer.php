<?php

declare(strict_types=1);

namespace ZiraPHP\Templating;

use Twig\Environment;
use Twig\Error\Error;
use Twig\Error\LoaderError;
use ZiraPHP\Templating\Exception\TemplateNotFoundException;
use ZiraPHP\Templating\Exception\TemplatingException;

/**
 * Renders templates with Twig. Twig errors become TemplatingException
 * (or TemplateNotFoundException); the original error is the previous
 * exception and keeps the template name and line.
 */
final class TwigRenderer implements TemplateRendererInterface
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function getEnvironment(): Environment
    {
        return $this->twig;
    }

    public function render(string $name, array $context = []): string
    {
        try {
            return $this->twig->render($name, $context);
        } catch (LoaderError $e) {
            throw new TemplateNotFoundException($e->getMessage(), 0, $e);
        } catch (Error $e) {
            throw new TemplatingException($e->getMessage(), 0, $e);
        }
    }

    /**
     * Render one block of a template, e.g. a fragment for an HTMX or AJAX response.
     *
     * @param array<string, mixed> $context
     */
    public function renderBlock(string $name, string $block, array $context = []): string
    {
        try {
            $template = $this->twig->load($name);
            if (!$template->hasBlock($block, $context)) {
                throw new TemplatingException(sprintf('Template "%s" has no block "%s".', $name, $block));
            }

            return $template->renderBlock($block, $context);
        } catch (LoaderError $e) {
            throw new TemplateNotFoundException($e->getMessage(), 0, $e);
        } catch (Error $e) {
            throw new TemplatingException($e->getMessage(), 0, $e);
        }
    }

    public function exists(string $name): bool
    {
        return $this->twig->getLoader()->exists($name);
    }

    /** Make a variable available in every template. Call before the first render. */
    public function addGlobal(string $name, mixed $value): void
    {
        $this->twig->addGlobal($name, $value);
    }
}
