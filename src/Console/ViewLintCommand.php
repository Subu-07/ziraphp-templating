<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Source;
use ZiraPHP\Templating\TemplateFinder;

/** Checks templates for syntax errors without rendering them. */
#[AsCommand(name: 'view:lint', description: 'Check templates for syntax errors')]
final class ViewLintCommand extends Command
{
    public function __construct(private readonly Environment $twig)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'templates',
            InputArgument::IS_ARRAY | InputArgument::OPTIONAL,
            'Template names to check (default: every template)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $names = $input->getArgument('templates');
        $templates = (new TemplateFinder($this->twig))->find();
        if (is_array($names) && $names !== []) {
            $selected = [];
            foreach ($names as $name) {
                if (is_string($name)) {
                    $selected[$name] = $templates[$name] ?? null;
                }
            }
            $templates = $selected;
        }

        if ($templates === []) {
            $output->writeln('<comment>No templates found.</comment>');

            return self::SUCCESS;
        }

        $errors = 0;
        foreach ($templates as $name => $path) {
            $error = $this->lint($name, $path);
            if ($error === null) {
                $output->writeln('<info>OK</info> ' . $name, OutputInterface::VERBOSITY_VERBOSE);
                continue;
            }
            ++$errors;
            $output->writeln(sprintf('<error>ERROR</error> %s: %s', $name, $error));
        }

        if ($errors > 0) {
            $output->writeln(sprintf('<error>%d of %d template(s) have errors.</error>', $errors, count($templates)));

            return self::FAILURE;
        }
        $output->writeln(sprintf('<info>All %d template(s) are valid.</info>', count($templates)));

        return self::SUCCESS;
    }

    private function lint(string $name, ?string $path): ?string
    {
        try {
            $source = $path === null
                ? $this->twig->getLoader()->getSourceContext($name)
                : new Source((string) file_get_contents($path), $name, $path);
            $this->twig->parse($this->twig->tokenize($source));
        } catch (Error $e) {
            return $e->getMessage();
        }

        return null;
    }
}
