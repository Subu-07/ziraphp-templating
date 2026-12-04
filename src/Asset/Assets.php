<?php

declare(strict_types=1);

namespace ZiraPHP\Templating\Asset;

use JsonException;
use ZiraPHP\Templating\Exception\ConfigurationException;

/**
 * Public URLs for static files.
 *
 *     $assets = new Assets('/static', manifest: 'public/build/manifest.json');
 *     $assets->url('app.js');   // "/static/app.3f9c2a.js" when the manifest maps it
 *
 * A manifest is a JSON object mapping source paths to built files, as written
 * by webpack ("app.js": "app.3f9c2a.js") or Vite ("app.js": {"file": "..."}).
 * Without a manifest entry, $version is added as "?v=...". Absolute URLs pass
 * through unchanged.
 */
final class Assets
{
    /** @var array<string, string>|null */
    private ?array $manifestEntries = null;

    public function __construct(
        private readonly string $baseUrl = '/',
        private readonly ?string $version = null,
        private readonly ?string $manifest = null,
    ) {
    }

    public function url(string $path): string
    {
        if (preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $path) === 1) {
            return $path;
        }

        $key = ltrim($path, '/');
        $entries = $this->entries();
        if (isset($entries[$key])) {
            return $this->prefix($entries[$key]);
        }

        $url = $this->prefix($key);
        if ($this->version === null || $this->version === '') {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . 'v=' . rawurlencode($this->version);
    }

    private function prefix(string $path): string
    {
        if (preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $path) === 1) {
            return $path;
        }

        return rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/');
    }

    /** @return array<string, string> */
    private function entries(): array
    {
        if ($this->manifestEntries !== null) {
            return $this->manifestEntries;
        }
        if ($this->manifest === null) {
            return $this->manifestEntries = [];
        }

        $json = is_file($this->manifest) ? file_get_contents($this->manifest) : false;
        if ($json === false) {
            throw new ConfigurationException(sprintf(
                'Asset manifest "%s" does not exist. Build your assets, or remove the manifest setting.',
                $this->manifest,
            ));
        }

        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ConfigurationException(
                sprintf('Asset manifest "%s" is not valid JSON: %s', $this->manifest, $e->getMessage()),
                0,
                $e,
            );
        }
        if (!is_array($data)) {
            throw new ConfigurationException(sprintf('Asset manifest "%s" must be a JSON object.', $this->manifest));
        }

        $entries = [];
        foreach ($data as $source => $target) {
            if (is_array($target)) {
                $target = $target['file'] ?? null;
            }
            if (is_string($target)) {
                $entries[ltrim((string) $source, '/')] = $target;
            }
        }

        return $this->manifestEntries = $entries;
    }
}
