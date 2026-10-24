<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Output;

use Webconsulting\WebconTemplates\Importer\ImporterException;

/**
 * XLIFF 2.0 source file (contract §8): `version="2.0"`, the 2.0 namespace,
 * `srcLang="en"`, one segment per unit, plain text only. Merging keeps every
 * existing unit (hand-added chrome labels survive) and updates or appends the
 * units the importer owns.
 */
final class XliffFile
{
    public const string NAMESPACE = 'urn:oasis:names:tc:xliff:document:2.0';

    /** @var array<string, array{source: string, note: ?string}> */
    private array $units = [];

    public function __construct(private readonly string $fileId) {}

    public static function parse(string $xml, string $fileId): self
    {
        $file = new self($fileId);
        $previous = libxml_use_internal_errors(true);
        $root = simplexml_load_string($xml);
        libxml_use_internal_errors($previous);
        if ($root === false) {
            throw new ImporterException(sprintf('Existing XLIFF %s is not well-formed.', $fileId), 1792101301);
        }
        $root->registerXPathNamespace('x', self::NAMESPACE);
        foreach ($root->xpath('//x:unit') ?: [] as $unit) {
            $id = (string)($unit['id'] ?? '');
            $unit->registerXPathNamespace('x', self::NAMESPACE);
            $source = $unit->xpath('x:segment/x:source');
            $note = $unit->xpath('x:notes/x:note');
            if ($id !== '') {
                $file->units[$id] = ['source' => (string)($source[0] ?? ''), 'note' => isset($note[0]) ? (string)$note[0] : null];
            }
        }

        return $file;
    }

    /** Sets a unit; returns true when it is new or its source changed. */
    public function set(string $id, string $source, ?string $note = null): bool
    {
        $changed = !isset($this->units[$id]) || $this->units[$id]['source'] !== $source;
        $this->units[$id] = ['source' => $source, 'note' => $note ?? ($this->units[$id]['note'] ?? null)];

        return $changed;
    }

    /**
     * @return array<string, string>
     */
    public function sources(): array
    {
        return array_map(static fn(array $unit): string => $unit['source'], $this->units);
    }

    public function render(): string
    {
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<xliff version="2.0" xmlns="' . self::NAMESPACE . '" srcLang="en">' . "\n";
        $xml .= '  <file id="' . $e($this->fileId) . '">' . "\n";
        foreach ($this->units as $id => $unit) {
            $xml .= '    <unit id="' . $e($id) . '">' . "\n";
            if ($unit['note'] !== null && $unit['note'] !== '') {
                $xml .= '      <notes>' . "\n" . '        <note>' . $e($unit['note']) . '</note>' . "\n" . '      </notes>' . "\n";
            }
            $xml .= '      <segment>' . "\n" . '        <source>' . $e($unit['source']) . '</source>' . "\n" . '      </segment>' . "\n";
            $xml .= '    </unit>' . "\n";
        }

        return $xml . '  </file>' . "\n" . '</xliff>' . "\n";
    }
}
