<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Tests\Fixtures;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class ShoutExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [new TwigFilter('shout', static fn (string $value): string => strtoupper($value))];
    }
}
