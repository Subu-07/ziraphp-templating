<?php

declare(strict_types=1);

namespace ZiraPHP\Templating;

use ZiraPHP\Templating\Exception\TemplateNotFoundException;
use ZiraPHP\Templating\Exception\TemplatingException;

/** Renders named templates to strings. */
interface TemplateRendererInterface
{
    /**
     * @param array<string, mixed> $context Variables available in the template.
     * @throws TemplateNotFoundException When the template or one it includes is missing.
     * @throws TemplatingException When the template has a syntax or runtime error.
     */
    public function render(string $name, array $context = []): string;

    public function exists(string $name): bool;
}
