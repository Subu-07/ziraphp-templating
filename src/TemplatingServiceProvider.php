<?php

declare(strict_types=1);

namespace ZiraPHP\Templating;

use Twig\Environment;
use Twig\Extension\ExtensionInterface;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Interfaces\ApplicationInterface;
use ZiraPHP\Interfaces\Container\ContainerInterface;
use ZiraPHP\Interfaces\Container\ServiceProviderInterface;
use ZiraPHP\Interfaces\Routing\RouterInterface;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;
use ZiraPHP\Templating\Asset\Assets;
use ZiraPHP\Templating\Console\ViewCacheCommand;
use ZiraPHP\Templating\Console\ViewClearCommand;
use ZiraPHP\Templating\Console\ViewLintCommand;
use ZiraPHP\Templating\Exception\ConfigurationException;

/**
 * Registers Twig in a ZiraPHP application.
 *
 * Configuration comes from the constructor, or from the "templating" key of
 * ziraphp/service-provider's configuration (config/templating.php); see
 * TwigFactory for the keys. "extensions" lists Twig extension classes, built
 * from the container. "debug" defaults to the application's debug mode.
 *
 * Binds Twig's Environment, TemplateRendererInterface (TwigRenderer), View
 * and Assets, and adds the view commands when ziraphp/console is installed.
 */
final class TemplatingServiceProvider implements ServiceProviderInterface
{
    public const COMMANDS = [ViewLintCommand::class, ViewCacheCommand::class, ViewClearCommand::class];

    /** ziraphp/console's command registry, referenced by name so the package stays optional. */
    private const COMMAND_COLLECTION = 'ZiraPHP\\Console\\CommandCollection';

    /** @param array<string, mixed>|null $config Overrides the "templating" configuration. */
    public function __construct(private readonly ?array $config = null)
    {
    }

    public function register(ContainerInterface $container): void
    {
        $container->singleton(
            TwigFactory::class,
            static fn (ContainerInterface $c): TwigFactory => new TwigFactory(self::basePath($c)),
        );
        $container->singleton(Environment::class, function (ContainerInterface $c): Environment {
            $config = $this->config($c);
            $router = $c->has(RouterInterface::class) ? $c->get(RouterInterface::class) : null;

            return self::typed($c, TwigFactory::class)->create(
                $config,
                $router instanceof RouterInterface ? $router : null,
                self::extensions($c, $config),
            );
        });
        $container->singleton(
            Assets::class,
            fn (ContainerInterface $c): Assets => self::typed($c, TwigFactory::class)->assets($this->config($c)),
        );
        $container->singleton(
            TwigRenderer::class,
            static fn (ContainerInterface $c): TwigRenderer => new TwigRenderer(self::typed($c, Environment::class)),
        );
        $container->singleton(TemplateRendererInterface::class, TwigRenderer::class);
        $container->singleton(
            View::class,
            static fn (ContainerInterface $c): View => new View(
                self::typed($c, TemplateRendererInterface::class),
                self::typed($c, Responder::class),
            ),
        );
    }

    public function boot(ApplicationInterface $application): void
    {
        $container = $application->getContainer();
        if ($container->bound(self::COMMAND_COLLECTION)) {
            $add = [$container->get(self::COMMAND_COLLECTION), 'add'];
            if (is_callable($add)) {
                $add(...self::COMMANDS);
            }
        }
    }

    /** @return array<string, mixed> */
    private function config(ContainerInterface $container): array
    {
        $config = $this->config ?? self::configuration($container);
        if (($config['debug'] ?? null) === null) {
            $config['debug'] = self::applicationDebug($container);
        }

        return $config;
    }

    /** @return array<string, mixed> */
    private static function configuration(ContainerInterface $container): array
    {
        if (!$container->has(ConfigInterface::class)) {
            return [];
        }
        $config = $container->get(ConfigInterface::class);
        if (!$config instanceof ConfigInterface) {
            return [];
        }
        $templating = $config->get('templating', []);
        if (!is_array($templating)) {
            throw new ConfigurationException('The "templating" configuration must be an array.');
        }

        /** @var array<string, mixed> $templating */
        return $templating;
    }

    private static function applicationDebug(ContainerInterface $container): bool
    {
        if (!$container->has(ApplicationInterface::class)) {
            return false;
        }
        $isDebug = [$container->get(ApplicationInterface::class), 'isDebug'];

        return is_callable($isDebug) && $isDebug() === true;
    }

    private static function basePath(ContainerInterface $container): string
    {
        if (!$container->has(ApplicationInterface::class)) {
            return '';
        }
        $application = $container->get(ApplicationInterface::class);

        return $application instanceof ApplicationInterface ? $application->basePath() : '';
    }

    /**
     * @param array<string, mixed> $config
     * @return list<ExtensionInterface>
     */
    private static function extensions(ContainerInterface $container, array $config): array
    {
        $classes = $config['extensions'] ?? [];
        if (!is_array($classes)) {
            throw new ConfigurationException('"extensions" must be a list of Twig extension classes.');
        }

        $extensions = [];
        foreach ($classes as $class) {
            $extension = is_string($class) ? $container->get($class) : $class;
            if (!$extension instanceof ExtensionInterface) {
                throw new ConfigurationException(sprintf(
                    'Twig extension "%s" must implement %s.',
                    is_string($class) ? $class : get_debug_type($class),
                    ExtensionInterface::class,
                ));
            }
            $extensions[] = $extension;
        }

        return $extensions;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    private static function typed(ContainerInterface $container, string $id): object
    {
        $service = $container->get($id);
        if (!$service instanceof $id) {
            throw new ConfigurationException(sprintf('Container entry "%s" is not a %s.', $id, $id));
        }

        return $service;
    }
}
