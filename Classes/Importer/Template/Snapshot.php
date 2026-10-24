<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Template;

use Webconsulting\WebconTemplates\Importer\ImporterException;

/**
 * Read access to Build/Templates/<slug>/snapshot/ as written by harvest.mjs:
 * routes.json, pages/, assets/ (+ aliases in assets.json), extras/, content/.
 *
 * URLs are resolved in two spaces: the upstream site (routes and files below
 * assets/) and the snapshot itself (extras/, content/), so a CSS file from a
 * release zip resolves `url(fonts/x.woff2)` next to itself.
 */
final class Snapshot
{
    /** @var array<string, array{file: string, title: string}> */
    private array $routes = [];

    /** @var array<string, array{sha256: string, bytes: int, kind: string}> */
    private array $files = [];

    /** @var array<string, string> dist path → snapshot path */
    private array $aliases = [];

    public function __construct(private readonly TemplateDefinition $template)
    {
        $dir = $template->snapshotDir();
        $routes = $this->readJson($dir . '/routes.json');
        foreach ((array)($routes['routes'] ?? []) as $route) {
            if (is_array($route) && is_string($route['route'] ?? null) && is_string($route['file'] ?? null)) {
                $this->routes[$route['route']] = ['file' => $route['file'], 'title' => is_string($route['title'] ?? null) ? $route['title'] : ''];
            }
        }
        $assets = $this->readJson($dir . '/assets.json');
        foreach ((array)($assets['files'] ?? []) as $path => $info) {
            if (is_string($path) && is_array($info) && is_string($info['sha256'] ?? null)) {
                $this->files[$path] = [
                    'sha256' => $info['sha256'],
                    'bytes' => is_int($info['bytes'] ?? null) ? $info['bytes'] : 0,
                    'kind' => is_string($info['kind'] ?? null) ? $info['kind'] : 'other',
                ];
            }
        }
        foreach ((array)($assets['aliases'] ?? []) as $from => $to) {
            if (is_string($from) && is_string($to)) {
                $this->aliases[$from] = $to;
            }
        }
    }

    public function template(): TemplateDefinition
    {
        return $this->template;
    }

    /**
     * @return array<string, array{file: string, title: string}>
     */
    public function routes(): array
    {
        return $this->routes;
    }

    public function hasRoute(string $route): bool
    {
        return isset($this->routes[$route]);
    }

    public function html(string $route): string
    {
        if (!isset($this->routes[$route])) {
            throw new ImporterException(sprintf('Route "%s" is not in the snapshot of %s (known: %s).', $route, $this->template->slug, implode(', ', array_keys($this->routes))), 1792100201);
        }

        return $this->read($this->routes[$route]['file']);
    }

    public function document(string $route): \Dom\HTMLDocument
    {
        return \Dom\HTMLDocument::createFromString($this->html($route), LIBXML_NOERROR);
    }

    /**
     * @return array{sha256: string, bytes: int, kind: string}|null
     */
    public function info(string $path): ?array
    {
        return $this->files[$path] ?? null;
    }

    /**
     * @return array<string, array{sha256: string, bytes: int, kind: string}>
     */
    public function files(): array
    {
        return $this->files;
    }

    public function has(string $path): bool
    {
        return isset($this->files[$path]) || is_file($this->absolute($path));
    }

    public function absolute(string $path): string
    {
        if (str_contains('/' . $path . '/', '/../')) {
            throw new ImporterException(sprintf('Refusing snapshot path with "..": %s', $path), 1792100202);
        }
        // Derived files (Build/Templates/<slug>/derived/): made from upstream sources that the
        // built pages do not contain as images, e.g. the static end frame of a Lottie animation
        // (contract §10: no Lottie runtime). They pass the same assets.yaml gate as snapshot files.
        if (str_starts_with($path, 'derived/')) {
            return $this->template->templateDir() . '/' . $path;
        }

        return $this->template->snapshotDir() . '/' . ltrim($path, '/');
    }

    public function read(string $path): string
    {
        $file = $this->absolute($path);
        if (!is_file($file)) {
            throw new ImporterException(sprintf('Snapshot file %s not found.', $path), 1792100203);
        }

        return (string)file_get_contents($file);
    }

    /**
     * Resolves a URL referenced from $base to a snapshot path.
     *
     * $base is a route (`/`, `/about/`), a site file below assets/ (`assets/_astro/x.css`)
     * or another snapshot file (`extras/odera-astro/public/site.css`).
     */
    public function resolve(string $url, string $base): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || str_starts_with($url, '#') || preg_match('/^(data|mailto|tel|javascript|blob):/i', $url) === 1) {
            return null;
        }
        $url = (string)preg_replace('/[?#].*$/s', '', $url);
        if (str_starts_with($url, 'EXT:')) {
            return null;
        }

        if (str_starts_with($base, '/') || str_starts_with($base, 'assets/')) {
            $sitePath = $this->toSitePath($url, $base);
            if ($sitePath === null) {
                return null;
            }
            $candidate = 'assets/' . ltrim($sitePath, '/');
            if (isset($this->files[$candidate])) {
                return $candidate;
            }

            return $this->aliases[ltrim($sitePath, '/')] ?? null;
        }

        if (preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $url) === 1) {
            return null;
        }
        $candidate = self::normalise(dirname($base) . '/' . $url);

        return $this->has($candidate) ? $candidate : null;
    }

    /** True for URLs that point at the template's own site (relative or one of its origins). */
    public function isOwnUrl(string $url): bool
    {
        if (preg_match('#^(//|[a-z][a-z0-9+.-]*:)#i', $url) !== 1) {
            return true;
        }
        foreach ($this->template->siteOrigins as $origin) {
            if (str_starts_with($url, $origin . '/') || $url === $origin) {
                return true;
            }
        }

        return false;
    }

    /**
     * Site path (`/about/`) for an own URL, relative to a route or an assets/ file.
     */
    public function toSitePath(string $url, string $base): ?string
    {
        if (preg_match('#^(//|[a-z][a-z0-9+.-]*:)#i', $url) === 1) {
            $matched = null;
            foreach ($this->template->siteOrigins as $origin) {
                if (str_starts_with($url, $origin . '/') || $url === $origin) {
                    $matched = $origin;
                    break;
                }
            }
            if ($matched === null) {
                return null;
            }
            $url = substr($url, strlen($matched)) ?: '/';
        }
        $url = rawurldecode((string)preg_replace('/[?#].*$/s', '', $url));
        if (!str_starts_with($url, '/')) {
            $dir = str_starts_with($base, 'assets/') ? '/' . dirname(substr($base, 7)) . '/' : (str_ends_with($base, '/') ? $base : dirname($base) . '/');
            $url = $dir . $url;
        }
        $path = '/' . self::normalise($url);
        if (str_ends_with($url, '/') && !str_ends_with($path, '/')) {
            $path .= '/';
        }
        $templateBase = $this->template->base;
        if ($templateBase !== '/' && str_starts_with($path, rtrim($templateBase, '/') . '/')) {
            $path = substr($path, strlen(rtrim($templateBase, '/')));
        }

        return $path;
    }

    /** Collapses `.` and `..` segments; never climbs above the root. */
    public static function normalise(string $path): string
    {
        $out = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($out);
                continue;
            }
            $out[] = $segment;
        }

        return implode('/', $out);
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $file): array
    {
        if (!is_file($file)) {
            throw new ImporterException(sprintf('%s not found. Run node Build/Importer/harvest.mjs %s first.', $file, $this->template->slug), 1792100204);
        }
        $data = json_decode((string)file_get_contents($file), true);
        if (!is_array($data)) {
            throw new ImporterException(sprintf('%s is not valid JSON.', $file), 1792100205);
        }
        /** @var array<string, mixed> $data */
        return $data;
    }
}
