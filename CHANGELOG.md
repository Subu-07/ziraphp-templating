# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/). Until 1.0, minor versions
may contain breaking changes.

## [0.1.0] - 2026-12-04

### Added

- `TemplateRendererInterface` and `TwigRenderer`, which turns Twig errors into
  `TemplateNotFoundException` and `TemplatingException` and renders single
  blocks.
- `View`, rendering templates and blocks into PSR-7 HTML responses.
- `TwigFactory`, building a Twig environment from configuration: namespaced
  template paths, cache, debug, strict variables, autoescaping, globals and
  extensions.
- `path()`, `url()` and `asset()` Twig functions, and `Assets` with webpack
  and Vite manifest support and version query strings.
- `TemplateFinder`, listing the templates on the filesystem loader.
- Commands for `ziraphp/console`: `view:lint`, `view:cache` and `view:clear`.
- `TemplatingServiceProvider`, configured from `config/templating.php` and
  discoverable by `ziraphp/service-provider`.

[0.1.0]: https://github.com/Subu-07/ziraphp-templating/releases/tag/v0.1.0
