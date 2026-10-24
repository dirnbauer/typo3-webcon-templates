<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

use Webconsulting\WebconTemplates\Importer\Template\Snapshot;

/**
 * The working state of one import: the parsed route documents (mutated by the
 * DOM filters) and what the data filters produced (site data, labels, CSS,
 * drafts). Documents are parsed lazily from the snapshot.
 */
final class ImportDocument
{
    /** @var array<string, \Dom\HTMLDocument> */
    private array $documents = [];

    /** @var array<string, mixed> site definition of contract §7, built by the text filter */
    public array $siteData = [];

    /** @var array<string, string> XLIFF unit id → source, built by the labels filter */
    public array $labels = [];

    /** @var array<string, string> extension path → CSS, built by the css filter */
    public array $css = [];

    /** @var array<string, string> extension path → Fluid draft, built by the fluid filter */
    public array $drafts = [];

    /**
     * @param \Closure(string): \Dom\HTMLDocument $loader
     */
    private function __construct(private readonly \Closure $loader) {}

    public static function fromSnapshot(Snapshot $snapshot): self
    {
        return new self(static fn(string $route): \Dom\HTMLDocument => $snapshot->document($route));
    }

    /**
     * @param array<string, string> $pages route → HTML
     */
    public static function fromHtml(array $pages): self
    {
        $document = new self(static function (string $route) use ($pages): \Dom\HTMLDocument {
            if (!isset($pages[$route])) {
                throw new \InvalidArgumentException('No page for route ' . $route, 1792101001);
            }

            return \Dom\HTMLDocument::createFromString($pages[$route], LIBXML_NOERROR);
        });
        foreach (array_keys($pages) as $route) {
            $document->document($route);
        }

        return $document;
    }

    public function document(string $route): \Dom\HTMLDocument
    {
        return $this->documents[$route] ??= ($this->loader)($route);
    }

    /**
     * @return array<string, \Dom\HTMLDocument> the documents loaded so far
     */
    public function documents(): array
    {
        return $this->documents;
    }

    /** Stable serialisation of the whole state, for idempotence checks. */
    public function fingerprint(): string
    {
        $parts = [];
        ksort($this->documents);
        foreach ($this->documents as $route => $document) {
            $parts[] = $route . "\n" . $document->saveHtml();
        }
        $parts[] = json_encode([$this->siteData, $this->labels, $this->css, $this->drafts], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', implode("\n\0", $parts));
    }
}
