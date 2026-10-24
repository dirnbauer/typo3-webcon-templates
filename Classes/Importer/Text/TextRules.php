<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Text;

/**
 * Text rules of mapping.yaml `text:` — literal replacements, regexes, curly
 * quotes — plus the identity scrub (deny list). Every rule is idempotent:
 * applying the rules to their own output changes nothing.
 */
final readonly class TextRules
{
    /**
     * Strings that must never reach a site (contract §12): Formgong endpoints
     * and access keys, the Michelin trademark.
     */
    public const array DEFAULT_DENY = ['formgong.com/submit', 'fk_your_access_key', 'access_key', 'michelin'];

    /**
     * @param list<array{from: string, to: string}> $replace
     * @param list<array{pattern: string, to: string}> $regex
     * @param list<string> $deny
     */
    public function __construct(
        private bool $curlyQuotes = true,
        private array $replace = [],
        private array $regex = [],
        private array $deny = [],
    ) {}

    /**
     * @param list<array{from: string, to: string}> $extra field-level replacements, applied first
     */
    public function apply(string $text, array $extra = []): string
    {
        foreach ([...$extra, ...$this->replace] as $rule) {
            $text = str_replace($rule['from'], $rule['to'], $text);
        }
        foreach ($this->regex as $rule) {
            $text = (string)preg_replace($rule['pattern'], $rule['to'], $text);
        }
        if ($this->curlyQuotes) {
            $text = self::curl($text);
        }

        return $text;
    }

    /**
     * Straight quotes → typographic ones. Apostrophes inside or after a word
     * become ’, an opening single quote ‘; double quotes pair as “ ”.
     * Markup-looking text (`<a href="…">`) keeps its attribute quotes.
     */
    public static function curl(string $text): string
    {
        if (!str_contains($text, "'") && !str_contains($text, '"')) {
            return $text;
        }
        $parts = preg_split('/(<[^>]*>|\{\{[^}]*\}\})/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                continue;
            }
            $part = (string)preg_replace("/(?<=[\\p{L}\\p{N}.,!?;:)\\]’”])'/u", '’', $part);
            $part = str_replace("'", '‘', $part);
            $part = (string)preg_replace('/(^|[\s(\[{\x{2014}\x{2013}])"/u', '$1“', $part);
            $part = str_replace('"', '”', $part);
            $parts[$i] = $part;
        }

        return implode('', $parts);
    }

    /**
     * @return list<string> the deny-list entries found in $text (case-insensitive)
     */
    public function denied(string $text): array
    {
        $hits = [];
        foreach ([...self::DEFAULT_DENY, ...$this->deny] as $needle) {
            if ($needle !== '' && mb_stripos($text, $needle) !== false) {
                $hits[] = $needle;
            }
        }

        return $hits;
    }
}
