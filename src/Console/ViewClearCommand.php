<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Console;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Twig\Environment;

/** Deletes compiled templates. */
#[AsCommand(name: 'view:clear', description: 'Delete the compiled templates in the Twig cache')]
final class ViewClearCommand extends Command
{
    public function __construct(private readonly Environment $twig)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $cache = $this->twig->getCache(true);
        if (!is_string($cache)) {
            $output->writeln('<comment>The Twig cache is not a directory; nothing to clear.</comment>');

            return self::SUCCESS;
        }
        if (!is_dir($cache)) {
            $output->writeln('<info>The Twig cache is already empty.</info>');

            return self::SUCCESS;
        }

        $deleted = 0;
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($cache, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            if (!$item instanceof SplFileInfo) {
                continue;
            }
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } elseif (unlink($item->getPathname())) {
                ++$deleted;
            }
        }

        $output->writeln(sprintf('<info>Deleted %d compiled template(s) from %s.</info>', $deleted, $cache));

        return self::SUCCESS;
    }
}
