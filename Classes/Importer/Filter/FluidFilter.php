<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\Fluid\DraftBuilder;
use Webconsulting\WebconTemplates\Importer\Mapping\SectionRule;
use Webconsulting\WebconTemplates\Importer\Output\OutputWriter;

/**
 * `fluid` (contract §6): makes the documents Fluid-safe — comments dropped
 * (Fluid evaluates braces inside them; TYPO3SEARCH markers kept), foreign
 * prefixed tags such as <o:p> unwrapped — and, with --write-templates, emits
 * first-draft skins and chrome organisms only where no file exists yet:
 * - Resources/Private/Themes/<Theme>/ContentElements/<archetype>/frontend.fluid.html
 *   (one f:switch case per variant when a theme uses several)
 * - Resources/Private/Themes/<Theme>/Components/Organism/{SiteHeader,SiteMenu,SiteFooter}/…
 * Brace escaping happens in FluidSerializer; emitted Fluid is never re-parsed as HTML.
 */
final class FluidFilter implements TemplateFilter
{
    private const array ORGANISMS = ['header' => 'SiteHeader', 'menu' => 'SiteMenu', 'footer' => 'SiteFooter'];

    public function id(): string
    {
        return 'fluid';
    }

    public function apply(ImportDocument $document, FilterContext $context): void
    {
        foreach ($context->routes() as $route) {
            $dom = $document->document($route);
            $this->clean($dom);
        }

        $drafts = $this->sectionDrafts($document, $context) + $this->chromeDrafts($document, $context);
        $document->drafts = $drafts;
        if (!$context->options->writeTemplates) {
            $context->report->note($this->id(), sprintf('%d draft file(s) available; pass --write-templates to write the missing ones.', count($drafts)));

            return;
        }
        foreach ($drafts as $path => $fluid) {
            $action = $context->writer->write($path, $fluid, OutputWriter::CREATE, $this->id());
            $context->report->count($this->id(), $action === 'create' ? 'drafts written' : 'drafts kept (file exists)');
        }
    }

    private function clean(\Dom\HTMLDocument $dom): void
    {
        $comments = [];
        $walker = static function (\Dom\Node $node) use (&$walker, &$comments): void {
            foreach ($node->childNodes as $child) {
                if ($child instanceof \Dom\Comment) {
                    $comments[] = $child;
                } elseif ($child->hasChildNodes()) {
                    $walker($child);
                }
            }
        };
        $walker($dom);
        foreach ($comments as $comment) {
            if (!in_array(trim($comment->data), ['TYPO3SEARCH_begin', 'TYPO3SEARCH_end'], true)) {
                $comment->remove();
            }
        }
        foreach (Query::all($dom, '*') as $element) {
            if ($element->namespaceURI === 'http://www.w3.org/1999/xhtml' && str_contains($element->localName, ':')) {
                Query::unwrap($element);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function sectionDrafts(ImportDocument $document, FilterContext $context): array
    {
        $builder = new DraftBuilder();
        /** @var array<string, array<string, array{section: SectionRule, fluid: string}>> $byArchetype */
        $byArchetype = [];
        foreach (Extraction::usedSections($context) as $section) {
            if (!str_starts_with($section->ctype, 'webcon_templates_')) {
                continue;
            }
            $root = Extraction::sectionRoot($document, $section);
            if ($root === null) {
                continue;
            }
            $variant = $section->variant ?? 'default';
            if (isset($byArchetype[$section->archetype][$variant])) {
                continue;
            }
            $byArchetype[$section->archetype][$variant] = ['section' => $section, 'fluid' => $builder->section($section, $root)];
        }
        $drafts = [];
        foreach ($byArchetype as $archetype => $variants) {
            $path = $context->template->privateThemeDir() . '/ContentElements/' . $archetype . '/frontend.fluid.html';
            $keys = array_map(static fn(array $v): string => $v['section']->key, $variants);
            $header = sprintf(
                "<f:comment>\n  First draft: %s, section(s) %s of route %s.\n  Hand-refine freely: the importer never overwrites this file. Compose atoms/molecules of this theme;\n  keep upstream class names and DOM nesting (contract §4).\n</f:comment>\n",
                $context->generatedBy(),
                implode(', ', $keys),
                $context->mapping->route,
            );
            if (count($variants) === 1) {
                $drafts[$path] = $header . reset($variants)['fluid'] . "\n";
                continue;
            }
            $body = '<f:switch expression="{data.layout}">' . "\n";
            $first = true;
            foreach ($variants as $variant => $draft) {
                $layout = $context->archetypes->layout($archetype, $variant) ?? $draft['section']->layout ?? 0;
                $body .= $first
                    ? '<f:defaultCase>' . "\n" . $draft['fluid'] . "\n" . '</f:defaultCase>' . "\n"
                    : '<f:case value="' . $layout . '">' . "\n" . $draft['fluid'] . "\n" . '</f:case>' . "\n";
                $first = false;
            }
            // f:defaultCase must come last in Fluid's f:switch.
            $body = $this->moveDefaultLast($body);
            $drafts[$path] = $header . $body . '</f:switch>' . "\n";
        }

        return $drafts;
    }

    /**
     * @return array<string, string>
     */
    private function chromeDrafts(ImportDocument $document, FilterContext $context): array
    {
        $builder = new DraftBuilder();
        $drafts = [];
        foreach (self::ORGANISMS as $part => $name) {
            $selector = $context->mapping->layout[$part];
            if ($selector === null) {
                continue;
            }
            $root = Query::one($document->document($context->mapping->route), $selector);
            if ($root === null) {
                $context->report->warn($this->id(), sprintf('layout.%s: "%s" matches nothing.', $part, $selector));
                continue;
            }
            $path = sprintf('%s/Components/Organism/%s/%s.fluid.html', $context->template->privateThemeDir(), $name, $name);
            $drafts[$path] = sprintf(
                "<f:comment>\n  First draft of the %s organism: %s (static upstream markup).\n  Replace the static nav with the mainMenu data, brand facts with site settings (contract §11).\n</f:comment>\n<f:argument name=\"class\" type=\"string\" optional=\"{true}\" default=\"\" />\n%s\n",
                $name,
                $context->generatedBy(),
                $builder->staticMarkup($root),
            );
        }

        return $drafts;
    }

    private function moveDefaultLast(string $body): string
    {
        if (preg_match('/<f:defaultCase>.*?<\/f:defaultCase>\n/s', $body, $m) !== 1) {
            return $body;
        }

        return str_replace($m[0], '', $body) . $m[0];
    }
}
