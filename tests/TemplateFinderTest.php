<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Tests;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;
use ZiraPHP\Templating\TemplateFinder;
use ZiraPHP\Templating\Tests\Fixtures\TempDirectory;

final class TemplateFinderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = TempDirectory::create([
            'main/home.html.twig' => '',
            'main/posts/show.html.twig' => '',
            'main/notes.txt' => '',
            'theme/home.html.twig' => '',
            'theme/layout.html.twig' => '',
            'admin/dashboard.html.twig' => '',
            'admin/emails/welcome.txt.twig' => '',
        ]);
    }

    protected function tearDown(): void
    {
        TempDirectory::remove($this->directory);
    }

    public function testListsTemplatesByName(): void
    {
        $loader = new FilesystemLoader();
        $loader->addPath($this->directory . '/main');
        $loader->addPath($this->directory . '/theme');
        $loader->addPath($this->directory . '/admin', 'admin');

        $templates = (new TemplateFinder(new Environment($loader)))->find();

        self::assertSame([
            '@admin/dashboard.html.twig',
            '@admin/emails/welcome.txt.twig',
            'home.html.twig',
            'layout.html.twig',
            'posts/show.html.twig',
        ], array_keys($templates));
        self::assertSame(
            realpath($this->directory . '/main/home.html.twig'),
            realpath($templates['home.html.twig']),
        );
    }

    public function testFiltersByExtension(): void
    {
        $loader = new FilesystemLoader([$this->directory . '/main']);

        $templates = (new TemplateFinder(new Environment($loader)))->find(['txt']);

        self::assertSame(['notes.txt'], array_keys($templates));
    }

    public function testIgnoresOtherLoaders(): void
    {
        self::assertSame([], (new TemplateFinder(new Environment(new ArrayLoader(['a' => 'b']))))->find());
    }
}
