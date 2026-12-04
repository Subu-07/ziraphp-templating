<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Tests;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use ZiraPHP\Templating\Exception\TemplateNotFoundException;
use ZiraPHP\Templating\Exception\TemplatingException;
use ZiraPHP\Templating\TwigRenderer;

final class TwigRendererTest extends TestCase
{
    private TwigRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new TwigRenderer(new Environment(new ArrayLoader([
            'hello.html.twig' => 'Hello {{ name }}!',
            'escape.html.twig' => '{{ html }}',
            'broken.html.twig' => '{% if %}',
            'page.html.twig' => '<h1>{% block title %}{{ title }}{% endblock %}</h1>{% block body %}Body{% endblock %}',
            'error.html.twig' => '{{ missing.call() }}',
        ]), ['strict_variables' => true]));
    }

    public function testRendersATemplate(): void
    {
        self::assertSame('Hello Ada!', $this->renderer->render('hello.html.twig', ['name' => 'Ada']));
    }

    public function testEscapesOutput(): void
    {
        self::assertSame('&lt;b&gt;', $this->renderer->render('escape.html.twig', ['html' => '<b>']));
    }

    public function testReportsAMissingTemplate(): void
    {
        $this->expectException(TemplateNotFoundException::class);
        $this->expectExceptionMessage('missing.html.twig');

        $this->renderer->render('missing.html.twig');
    }

    public function testWrapsSyntaxErrors(): void
    {
        try {
            $this->renderer->render('broken.html.twig');
            self::fail('Expected a TemplatingException.');
        } catch (TemplatingException $e) {
            self::assertNotInstanceOf(TemplateNotFoundException::class, $e);
            self::assertInstanceOf(SyntaxError::class, $e->getPrevious());
        }
    }

    public function testWrapsRuntimeErrors(): void
    {
        $this->expectException(TemplatingException::class);

        $this->renderer->render('error.html.twig');
    }

    public function testRendersABlock(): void
    {
        self::assertSame('Posts', $this->renderer->renderBlock('page.html.twig', 'title', ['title' => 'Posts']));
        self::assertSame('Body', $this->renderer->renderBlock('page.html.twig', 'body'));
    }

    public function testRejectsAnUnknownBlock(): void
    {
        $this->expectException(TemplatingException::class);
        $this->expectExceptionMessage('Template "page.html.twig" has no block "sidebar".');

        $this->renderer->renderBlock('page.html.twig', 'sidebar');
    }

    public function testRenderBlockReportsAMissingTemplate(): void
    {
        $this->expectException(TemplateNotFoundException::class);

        $this->renderer->renderBlock('missing.html.twig', 'body');
    }

    public function testRenderBlockWrapsSyntaxErrors(): void
    {
        $this->expectException(TemplatingException::class);

        $this->renderer->renderBlock('broken.html.twig', 'body');
    }

    public function testChecksWhetherATemplateExists(): void
    {
        self::assertTrue($this->renderer->exists('hello.html.twig'));
        self::assertFalse($this->renderer->exists('missing.html.twig'));
    }

    public function testAddsGlobals(): void
    {
        $this->renderer->addGlobal('name', 'Grace');

        self::assertSame('Hello Grace!', $this->renderer->render('hello.html.twig'));
        self::assertSame(['name' => 'Grace'], array_intersect_key(
            $this->renderer->getEnvironment()->getGlobals(),
            ['name' => true],
        ));
    }
}
