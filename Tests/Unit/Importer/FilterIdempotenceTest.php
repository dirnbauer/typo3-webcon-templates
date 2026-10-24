<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Importer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Importer\ImportReport;
use Webconsulting\WebconTemplates\Importer\ImportRunner;
use Webconsulting\WebconTemplates\Tests\Unit\Importer\Fixture\FixtureRun;
use Webconsulting\WebconTemplates\Tests\Unit\Importer\Fixture\TemplateFixture;

/**
 * Contract §6: every filter is idempotent, f(f(x)) == f(x) — on the documents
 * and on the files it would write.
 */
final class FilterIdempotenceTest extends TestCase
{
    private ?FixtureRun $fixture = null;

    protected function setUp(): void
    {
        $this->fixture = TemplateFixture::create(writeTemplates: true);
    }

    protected function tearDown(): void
    {
        $this->fixture?->cleanUp();
        $this->fixture = null;
    }

    private function fixture(): FixtureRun
    {
        return $this->fixture ?? throw new \LogicException('setUp() did not run.', 1792200002);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filterIds(): iterable
    {
        foreach (array_keys(ImportRunner::filters()) as $id) {
            yield $id => [$id];
        }
    }

    #[Test]
    #[DataProvider('filterIds')]
    public function applyingAFilterTwiceChangesNothing(string $id): void
    {
        $filter = ImportRunner::filters()[$id];
        $report = new ImportReport();
        $context = $this->fixture()->context($report);
        $document = TemplateFixture::document($context);
        // Load every route the mapping reads, so the fingerprint covers them.
        foreach ($context->routes() as $route) {
            $document->document($route);
        }

        $filter->apply($document, $context);
        $once = $document->fingerprint();
        $planOnce = $context->writer->plan();

        $filter->apply($document, $context);
        self::assertSame($once, $document->fingerprint(), sprintf('%s is not idempotent on the documents.', $id));
        self::assertSame(
            array_map(static fn(array $e): int => $e['bytes'], $planOnce),
            array_map(static fn(array $e): int => $e['bytes'], $context->writer->plan()),
            sprintf('%s plans different files on the second run.', $id),
        );
        self::assertSame([], $report->errors(), sprintf('%s reported errors: %s', $id, json_encode($report->errors())));
    }

    #[Test]
    public function theWholeChainIsIdempotent(): void
    {
        $context = $this->fixture()->context();
        $document = TemplateFixture::document($context);
        foreach ($context->routes() as $route) {
            $document->document($route);
        }
        foreach (ImportRunner::filters() as $filter) {
            $filter->apply($document, $context);
        }
        $once = $document->fingerprint();
        foreach (ImportRunner::filters() as $filter) {
            $filter->apply($document, $context);
        }
        self::assertSame($once, $document->fingerprint());
    }

    #[Test]
    public function aSecondImportWritesNothing(): void
    {
        $run = TemplateFixture::create(writeTemplates: true, dryRun: false);
        try {
            $runner = new ImportRunner($run->root);
            $first = $runner->run(new \Webconsulting\WebconTemplates\Importer\ImportOptions('demo', writeTemplates: true));
            self::assertSame([], $first->errors(), (string)json_encode($first->errors()));
            self::assertGreaterThan(0, $first->written());

            $second = $runner->run(new \Webconsulting\WebconTemplates\Importer\ImportOptions('demo', writeTemplates: true));
            self::assertSame(0, $second->written(), 'Second run wrote: ' . json_encode(array_filter($second->plan(), static fn(array $e): bool => $e['action'] !== 'unchanged' && $e['action'] !== 'skip-exists')));
        } finally {
            $run->cleanUp();
        }
    }
}
