<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\Output\OutputWriter;
use Webconsulting\WebconTemplates\Importer\Output\XliffFile;

/**
 * `labels` — the XLIFF half of contract §6 `text`: theme chrome strings
 * (skip link, menu toggle, slider controls, copyright …) → units of
 * Resources/Private/Language/Themes/<snake>.xlf (domain
 * webcon_templates.themes.<snake>). Literal sources are ICU MessageFormat;
 * every pattern must compile with \MessageFormatter, because TYPO3 prints an
 * invalid pattern raw. Existing units the mapping does not own are kept.
 */
final class LabelsFilter implements TemplateFilter
{
    public function id(): string
    {
        return 'labels';
    }

    public function apply(ImportDocument $document, FilterContext $context): void
    {
        if ($context->mapping->labels === []) {
            return;
        }
        $path = 'Resources/Private/Language/Themes/' . $context->template->snake() . '.xlf';
        $fileId = 'webcon_templates.themes.' . $context->template->snake();
        $existing = $context->writer->planned($path);
        $xliff = $existing !== null ? XliffFile::parse($existing, $fileId) : new XliffFile($fileId);

        $changed = 0;
        $pristine = [];
        foreach ($context->mapping->labels as $id => $rule) {
            if ($rule->source !== null) {
                $source = $rule->source;
            } else {
                $route = $rule->route ?? $context->mapping->route;
                // Chrome strings come from the pristine page: section drops and
                // strip rules must not take a label away.
                $pristine[$route] ??= $context->snapshot->document($route);
                $element = Query::one($pristine[$route], (string)$rule->select);
                if ($element === null) {
                    $context->report->error($this->id(), sprintf('label %s: selector "%s" matches nothing on %s (stale anchor).', $id, $rule->select, $route));
                    continue;
                }
                $source = $rule->attr !== null ? trim((string)$element->getAttribute($rule->attr)) : $context->extractor->text($element);
                // Read text is literal: braces and apostrophes must not become ICU syntax.
                $source = $this->icuLiteral($context->textRules->apply($source));
            }
            if (($hits = $context->textRules->denied($source)) !== []) {
                $context->report->error($this->id(), sprintf('label %s contains denied "%s".', $id, implode('", "', $hits)));
                continue;
            }
            if (!$this->compiles($source)) {
                $context->report->error($this->id(), sprintf('label %s: "%s" is not a valid ICU MessageFormat pattern.', $id, $source));
                continue;
            }
            if ($xliff->set($id, $source, $rule->note)) {
                $changed++;
            }
            $document->labels[$id] = $source;
        }
        $action = $context->writer->write($path, $xliff->render(), OutputWriter::BUILD, $this->id());
        $context->report->note($this->id(), sprintf('%s: %s (%d unit(s) from the mapping, %d changed, %d total)', $path, $action, count($context->mapping->labels), $changed, count($xliff->sources())));
    }

    private function icuLiteral(string $text): string
    {
        if (!str_contains($text, '{') && !str_contains($text, '}')) {
            return $text;
        }

        return (string)preg_replace('/([{}])/', "'$1'", str_replace("'", "''", $text));
    }

    private function compiles(string $pattern): bool
    {
        if (!class_exists(\MessageFormatter::class) || (!str_contains($pattern, '{') && !str_contains($pattern, "'"))) {
            return true;
        }
        try {
            return \MessageFormatter::create('en', $pattern) !== null;
        } catch (\Throwable) {
            return false;
        }
    }
}
