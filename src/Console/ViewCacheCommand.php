<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Twig\Environment;
use Twig\Error\Error;
use ZiraPHP\Templating\TemplateFinder;

/** Compiles every template into the cache so the first requests do not have to. */
#[AsCommand(name: 'view:cache', description: 'Compile every template into the Twig cache')]
final class ViewCacheCommand extends Command
{
    public function __construct(private readonly Environment $twig)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->twig->getCache() === false) {
            $output->writeln('<comment>The Twig cache is disabled; nothing to compile.</comment>');

            return self::SUCCESS;
        }

        $templates = array_keys((new TemplateFinder($this->twig))->find());
        $failed = 0;
        foreach ($templates as $name) {
            try {
                $this->twig->load($name);
            } catch (Error $e) {
                ++$failed;
                $output->writeln(sprintf('<error>%s: %s</error>', $name, $e->getMessage()));
            }
        }

        if ($failed > 0) {
            return self::FAILURE;
        }
        $output->writeln(sprintf('<info>Compiled %d template(s).</info>', count($templates)));

        return self::SUCCESS;
    }
}
