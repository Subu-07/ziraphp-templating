<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use ZiraPHP\Interfaces\Routing\RouterInterface;
use ZiraPHP\Templating\Asset\Assets;
use ZiraPHP\Templating\Exception\ConfigurationException;

/**
 * Twig functions for ZiraPHP:
 *
 *     <a href="{{ path('posts.show', {id: post.id}) }}">...</a>
 *     <link rel="canonical" href="{{ url('posts.show', {id: post.id}) }}">
 *     <script src="{{ asset('app.js') }}"></script>
 */
final class ZiraExtension extends AbstractExtension
{
    /**
     * @param string|null $baseUrl Scheme and host for url(), e.g. "https://example.com".
     */
    public function __construct(
        private readonly ?RouterInterface $router = null,
        private readonly Assets $assets = new Assets(),
        private readonly ?string $baseUrl = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('path', $this->path(...)),
            new TwigFunction('url', $this->url(...)),
            new TwigFunction('asset', $this->assets->url(...)),
        ];
    }

    /**
     * The path of a named route.
     *
     * @param array<string, string|int|float> $parameters
     */
    public function path(string $name, array $parameters = []): string
    {
        if ($this->router === null) {
            throw new ConfigurationException('path() and url() need a router.');
        }

        return $this->router->generate($name, $parameters);
    }

    /**
     * The absolute URL of a named route.
     *
     * @param array<string, string|int|float> $parameters
     */
    public function url(string $name, array $parameters = []): string
    {
        if ($this->baseUrl === null || $this->baseUrl === '') {
            throw new ConfigurationException('url() needs a base URL; set "base_url" in the templating configuration.');
        }

        return rtrim($this->baseUrl, '/') . '/' . ltrim($this->path($name, $parameters), '/');
    }
}
