<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Tests\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use ZiraPHP\Templating\Console\ViewCacheCommand;
use ZiraPHP\Templating\Console\ViewClearCommand;
use ZiraPHP\Templating\Console\ViewLintCommand;
use ZiraPHP\Templating\Tests\Fixtures\TempDirectory;

final class CommandsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = TempDirectory::create([
            'templates/home.html.twig' => '{% extends "layout.html.twig" %}{% block body %}Home{% endblock %}',
            'templates/layout.html.twig' => '<body>{% block body %}{% endblock %}</body>',
        ]);
    }

    protected function tearDown(): void
    {
        TempDirectory::remove($this->directory);
    }

    private function twig(string|false $cache = false): Environment
    {
        return new Environment(new FilesystemLoader([$this->directory . '/templates']), ['cache' => $cache]);
    }

    private function broken(): void
    {
        TempDirectory::write($this->directory, ['templates/broken.html.twig' => '{% if %}']);
    }

    public function testLintPassesValidTemplates(): void
    {
        $tester = new CommandTester(new ViewLintCommand($this->twig()));

        self::assertSame(Command::SUCCESS, $tester->execute([], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]));
        self::assertStringContainsString('OK home.html.twig', $tester->getDisplay());
        self::assertStringContainsString('All 2 template(s) are valid.', $tester->getDisplay());
    }

    public function testLintReportsErrors(): void
    {
        $this->broken();
        $tester = new CommandTester(new ViewLintCommand($this->twig()));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('ERROR broken.html.twig', $tester->getDisplay());
        self::assertStringContainsString('1 of 3 template(s) have errors.', $tester->getDisplay());
    }

    public function testLintChecksNamedTemplates(): void
    {
        $this->broken();
        $tester = new CommandTester(new ViewLintCommand($this->twig()));

        self::assertSame(Command::SUCCESS, $tester->execute(['templates' => ['home.html.twig']]));
        self::assertStringContainsString('All 1 template(s) are valid.', $tester->getDisplay());

        self::assertSame(Command::FAILURE, $tester->execute(['templates' => ['missing.html.twig']]));
        self::assertStringContainsString('ERROR missing.html.twig', $tester->getDisplay());
    }

    public function testLintWithNoTemplates(): void
    {
        $empty = TempDirectory::create();
        try {
            $tester = new CommandTester(new ViewLintCommand(new Environment(new FilesystemLoader([$empty]))));

            self::assertSame(Command::SUCCESS, $tester->execute([]));
            self::assertStringContainsString('No templates found.', $tester->getDisplay());
        } finally {
            TempDirectory::remove($empty);
        }
    }

    public function testCacheCompilesEveryTemplateAndClearDeletesThem(): void
    {
        $cache = $this->directory . '/cache';
        $twig = $this->twig($cache);

        $tester = new CommandTester(new ViewCacheCommand($twig));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('Compiled 2 template(s).', $tester->getDisplay());
        self::assertCount(2, $this->compiled($cache));

        $tester = new CommandTester(new ViewClearCommand($twig));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('Deleted 2 compiled template(s)', $tester->getDisplay());
        self::assertSame([], $this->compiled($cache));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('Deleted 0 compiled template(s)', $tester->getDisplay());
    }

    public function testCacheReportsBrokenTemplates(): void
    {
        $this->broken();
        $tester = new CommandTester(new ViewCacheCommand($this->twig($this->directory . '/cache')));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('broken.html.twig', $tester->getDisplay());
    }

    public function testCommandsWithoutACacheDirectory(): void
    {
        $tester = new CommandTester(new ViewCacheCommand($this->twig()));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('cache is disabled', $tester->getDisplay());

        $tester = new CommandTester(new ViewClearCommand($this->twig()));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('not a directory', $tester->getDisplay());

        $tester = new CommandTester(new ViewClearCommand($this->twig($this->directory . '/nowhere')));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('already empty', $tester->getDisplay());
    }

    /** @return list<string> */
    private function compiled(string $cache): array
    {
        $files = [];
        if (!is_dir($cache)) {
            return $files;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($cache, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
