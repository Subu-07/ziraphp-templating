<?php

declare(strict_types=1);

namespace ZiraPHP\Templating;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/** Lists the templates a Twig environment can load from the filesystem. */
final class TemplateFinder
{
    public function __construct(private readonly Environment $twig)
    {
    }

    /**
     * Template name => file path, sorted by name. Main-namespace templates are
     * plain names ("home.html.twig"); others are "@namespace/name". When two
     * directories hold the same name, the first one wins, as when rendering.
     *
     * @param list<string> $extensions File extensions to include.
     * @return array<string, string>
     */
    public function find(array $extensions = ['twig']): array
    {
        $loader = $this->twig->getLoader();
        if (!$loader instanceof FilesystemLoader) {
            return [];
        }

        $templates = [];
        foreach ($loader->getNamespaces() as $namespace) {
            foreach ($loader->getPaths($namespace) as $directory) {
                foreach (self::files($directory, $extensions) as $relative => $path) {
                    $name = $namespace === FilesystemLoader::MAIN_NAMESPACE
                        ? $relative
                        : '@' . $namespace . '/' . $relative;
                    $templates[$name] ??= $path;
                }
            }
        }
        ksort($templates, SORT_STRING);

        return $templates;
    }

    /**
     * @param list<string> $extensions
     * @return array<string, string> Relative name with "/" separators => path.
     */
    private static function files(string $directory, array $extensions): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $files = [];
        $root = rtrim(str_replace('\\', '/', $directory), '/') . '/';
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            $wanted = $file instanceof SplFileInfo && $file->isFile()
                && in_array($file->getExtension(), $extensions, true);
            if (!$wanted) {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            $files[substr($path, strlen($root))] = $file->getPathname();
        }

        return $files;
    }
}
