<?php

declare(strict_types=1);

namespace ZiraPHP\Templating;

use Twig\Environment;
use Twig\Extension\DebugExtension;
use Twig\Extension\ExtensionInterface;
use Twig\Loader\FilesystemLoader;
use ZiraPHP\Interfaces\Routing\RouterInterface;
use ZiraPHP\Templating\Asset\Assets;
use ZiraPHP\Templating\Exception\ConfigurationException;
use ZiraPHP\Templating\Twig\ZiraExtension;

/**
 * Builds a Twig Environment from configuration:
 *
 *     [
 *         'paths' => ['templates', 'admin' => 'templates/admin'],  // "admin" templates are "@admin/..."
 *         'cache' => 'var/cache/twig',      // false to compile on every request
 *         'debug' => false,                 // adds dump() and reloads changed templates
 *         'strict_variables' => null,       // defaults to debug
 *         'auto_reload' => null,            // defaults to debug
 *         'autoescape' => 'html',           // or 'name' (by file extension), or false
 *         'globals' => ['app_name' => 'Acme'],
 *         'base_url' => 'https://example.com',
 *         'assets' => ['base_url' => '/', 'version' => null, 'manifest' => null],
 *     ]
 *
 * Relative paths are resolved against the base path.
 */
final class TwigFactory
{
    public const DEFAULT_PATHS = ['templates'];

    public const DEFAULT_CACHE = 'var/cache/twig';

    public function __construct(private readonly string $basePath = '')
    {
    }

    /**
     * @param array<string, mixed> $config
     * @param list<ExtensionInterface> $extensions Added after the built-in ones.
     */
    public function create(array $config = [], ?RouterInterface $router = null, array $extensions = []): Environment
    {
        $debug = self::bool($config, 'debug', false);
        $twig = new Environment($this->loader($config), [
            'debug' => $debug,
            'cache' => $this->cache($config),
            'strict_variables' => self::bool($config, 'strict_variables', $debug),
            'auto_reload' => self::bool($config, 'auto_reload', $debug),
            'autoescape' => $this->autoescape($config),
            'charset' => self::string($config, 'charset') ?? 'UTF-8',
        ]);

        $twig->addExtension(new ZiraExtension($router, $this->assets($config), self::string($config, 'base_url')));
        if ($debug) {
            $twig->addExtension(new DebugExtension());
        }
        foreach ($extensions as $extension) {
            $twig->addExtension($extension);
        }

        $globals = $config['globals'] ?? [];
        if (!is_array($globals)) {
            throw new ConfigurationException('"globals" must be an array of name => value.');
        }
        foreach ($globals as $name => $value) {
            $twig->addGlobal((string) $name, $value);
        }

        return $twig;
    }

    /** @param array<string, mixed> $config */
    public function loader(array $config): FilesystemLoader
    {
        $paths = $config['paths'] ?? self::DEFAULT_PATHS;
        if (is_string($paths)) {
            $paths = [$paths];
        }
        if (!is_array($paths)) {
            throw new ConfigurationException('"paths" must be a directory or a list of directories.');
        }

        $loader = new FilesystemLoader();
        foreach ($paths as $namespace => $directories) {
            $namespace = is_int($namespace) || $namespace === '' ? FilesystemLoader::MAIN_NAMESPACE : $namespace;
            foreach (is_array($directories) ? $directories : [$directories] as $directory) {
                if (!is_string($directory) || $directory === '') {
                    throw new ConfigurationException('Template paths must be directory names.');
                }
                $directory = $this->resolve($directory);
                if (!is_dir($directory)) {
                    throw new ConfigurationException(sprintf('Template directory "%s" does not exist.', $directory));
                }
                $loader->addPath($directory, $namespace);
            }
        }

        return $loader;
    }

    /** @param array<string, mixed> $config */
    public function assets(array $config): Assets
    {
        $assets = $config['assets'] ?? [];
        if (!is_array($assets)) {
            throw new ConfigurationException('"assets" must be an array.');
        }
        $manifest = self::string($assets, 'manifest');

        return new Assets(
            self::string($assets, 'base_url') ?? '/',
            self::string($assets, 'version'),
            $manifest === null ? null : $this->resolve($manifest),
        );
    }

    /** @param array<string, mixed> $config */
    public function cache(array $config): string|false
    {
        $cache = array_key_exists('cache', $config) ? $config['cache'] : self::DEFAULT_CACHE;
        if ($cache === false || $cache === null) {
            return false;
        }
        if (!is_string($cache) || $cache === '') {
            throw new ConfigurationException('"cache" must be a directory or false.');
        }

        return $this->resolve($cache);
    }

    /** @param array<string, mixed> $config */
    private function autoescape(array $config): string|false
    {
        $autoescape = $config['autoescape'] ?? 'html';
        if ($autoescape === false) {
            return false;
        }
        if (is_string($autoescape) && $autoescape !== '') {
            return $autoescape;
        }

        throw new ConfigurationException('"autoescape" must be a strategy name such as "html" or "name", or false.');
    }

    private function resolve(string $path): string
    {
        $absolute = str_starts_with($path, '/') || str_starts_with($path, '\\')
            || preg_match('~^[A-Za-z]:[/\\\\]~', $path) === 1;
        if ($absolute || $this->basePath === '') {
            return $path;
        }

        return rtrim($this->basePath, '/\\') . DIRECTORY_SEPARATOR . $path;
    }

    /** @param array<array-key, mixed> $config */
    private static function bool(array $config, string $key, bool $default): bool
    {
        $value = $config[$key] ?? $default;
        if (!is_bool($value)) {
            throw new ConfigurationException(sprintf('"%s" must be true or false.', $key));
        }

        return $value;
    }

    /** @param array<array-key, mixed> $config */
    private static function string(array $config, string $key): ?string
    {
        $value = $config[$key] ?? null;
        if ($value !== null && !is_string($value)) {
            throw new ConfigurationException(sprintf('"%s" must be a string.', $key));
        }

        return $value;
    }
}
