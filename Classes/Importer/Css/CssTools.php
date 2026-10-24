<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Css;

/**
 * Small, string-aware CSS helpers: top-level statements, url() rewriting,
 * @font-face extraction, layer removal and Tailwind v4 directive extraction.
 * No full parser: upstream CSS is kept verbatim apart from these edits.
 */
final class CssTools
{
    /**
     * Top-level statements: `prelude { block }` or `prelude;`, comments skipped.
     *
     * @return list<array{prelude: string, block: ?string, text: string, offset: int, length: int}>
     */
    public static function statements(string $css): array
    {
        $out = [];
        $length = strlen($css);
        $start = 0;
        $depth = 0;
        $blockStart = -1;
        $prelude = '';
        for ($i = 0; $i < $length; $i++) {
            $c = $css[$i];
            if ($c === '/' && ($css[$i + 1] ?? '') === '*') {
                $commentStart = $i;
                $end = strpos($css, '*/', $i + 2);
                $i = $end === false ? $length : $end + 1;
                if ($depth === 0 && trim(substr($css, $start, $commentStart - $start)) === '') {
                    $start = $i + 1;
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $i = self::skipString($css, $i);
                continue;
            }
            if ($c === '{') {
                if ($depth === 0) {
                    $prelude = trim(substr($css, $start, $i - $start));
                    $blockStart = $i + 1;
                }
                $depth++;
            } elseif ($c === '}') {
                $depth--;
                if ($depth === 0) {
                    $out[] = self::statement($css, $start, $i + 1, $prelude, substr($css, $blockStart, $i - $blockStart));
                    $start = $i + 1;
                }
                if ($depth < 0) {
                    $depth = 0;
                }
            } elseif ($c === ';' && $depth === 0) {
                $text = trim(substr($css, $start, $i + 1 - $start));
                if ($text !== ';') {
                    $out[] = self::statement($css, $start, $i + 1, rtrim($text, ';'), null);
                }
                $start = $i + 1;
            }
        }
        if (trim(substr($css, $start)) !== '') {
            $out[] = self::statement($css, $start, $length, trim(substr($css, $start)), null);
        }

        return $out;
    }

    /**
     * @return array{prelude: string, block: ?string, text: string, offset: int, length: int}
     */
    private static function statement(string $css, int $from, int $to, string $prelude, ?string $block): array
    {
        $raw = substr($css, $from, $to - $from);
        $lead = strlen($raw) - strlen(ltrim($raw));

        return ['prelude' => $prelude, 'block' => $block, 'text' => trim($raw), 'offset' => $from + $lead, 'length' => strlen(trim($raw))];
    }

    /**
     * @param callable(string): ?string $rewrite gets the raw url, returns the new one or null to keep it
     */
    public static function rewriteUrls(string $css, callable $rewrite): string
    {
        return (string)preg_replace_callback(
            '/url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)"\'\s]*))\s*\)/i',
            static function (array $m) use ($rewrite): string {
                $url = $m[1] !== '' ? $m[1] : ($m[2] ?? '') . ($m[3] ?? '');
                if ($url === '' || str_starts_with($url, 'data:') || str_starts_with($url, '#')) {
                    return $m[0];
                }
                $new = $rewrite($url);

                return $new === null ? $m[0] : 'url("' . str_replace('"', '%22', $new) . '")';
            },
            $css,
        );
    }

    /**
     * @return list<string> url() values (data: and #fragments excluded)
     */
    public static function urls(string $css): array
    {
        preg_match_all('/url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)"\'\s]*))\s*\)/i', $css, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $match) {
            $url = ($match[1] ?? '') . ($match[2] ?? '') . ($match[3] ?? '');
            if ($url !== '' && !str_starts_with($url, 'data:') && !str_starts_with($url, '#')) {
                $out[] = $url;
            }
        }

        return $out;
    }

    /** Removes `@import` of remote font services (Google Fonts, Bunny, Fontshare). */
    public static function stripRemoteImports(string $css): string
    {
        return (string)preg_replace('/@import\s+(?:url\()?\s*["\']?https?:\/\/(?:fonts\.googleapis\.com|fonts\.bunny\.net|api\.fontshare\.com)[^;]*;\s*/i', '', $css);
    }

    /**
     * @return list<string> the @font-face rules of $css, verbatim
     */
    public static function fontFaces(string $css): array
    {
        $out = [];
        foreach (self::statements($css) as $statement) {
            if ($statement['block'] !== null && strcasecmp($statement['prelude'], '@font-face') === 0) {
                $out[] = $statement['text'];
            }
        }

        return $out;
    }

    /**
     * Drops top-level `@layer <name> { … }` blocks for the given names (Tailwind
     * utilities are recompiled from the theme's own Fluid sources instead).
     *
     * @param list<string> $layers
     */
    public static function dropLayers(string $css, array $layers): string
    {
        if ($layers === []) {
            return $css;
        }
        // Cut from the end so earlier offsets stay valid; comments and spacing survive.
        foreach (array_reverse(self::statements($css)) as $statement) {
            if ($statement['block'] !== null && preg_match('/^@layer\s+([a-z0-9_-]+)$/i', $statement['prelude'], $m) === 1 && in_array($m[1], $layers, true)) {
                $css = substr($css, 0, $statement['offset']) . substr($css, $statement['offset'] + $statement['length']);
            }
        }

        return $css;
    }

    /**
     * Tailwind v4 directives a recompile needs: the theme, custom-variant,
     * utility, plugin and config at-rules. Everything else is in the upstream bundle.
     *
     * @return list<string>
     */
    public static function tailwindDirectives(string $css): array
    {
        $out = [];
        foreach (self::statements($css) as $statement) {
            if (preg_match('/^@(theme|custom-variant|utility|plugin|config)\b/i', $statement['prelude']) === 1) {
                $out[] = $statement['text'] . ($statement['block'] === null ? (str_ends_with($statement['text'], ';') ? '' : ';') : '');
            }
        }

        return $out;
    }

    /**
     * @return list<string> local `@import` targets (no url(), no remote, no tailwindcss package)
     */
    public static function localImports(string $css): array
    {
        $out = [];
        foreach (self::statements($css) as $statement) {
            if ($statement['block'] === null && preg_match('/^@import\s+(?:url\()?\s*["\']([^"\']+)["\']/i', $statement['prelude'], $m) === 1) {
                $target = $m[1];
                if (str_starts_with($target, '.') && !preg_match('#^https?://#', $target)) {
                    $out[] = $target;
                }
            }
        }

        return $out;
    }

    private static function skipString(string $css, int $i): int
    {
        $quote = $css[$i];
        $length = strlen($css);
        for ($j = $i + 1; $j < $length; $j++) {
            if ($css[$j] === '\\') {
                $j++;
                continue;
            }
            if ($css[$j] === $quote) {
                return $j;
            }
        }

        return $length;
    }
}
