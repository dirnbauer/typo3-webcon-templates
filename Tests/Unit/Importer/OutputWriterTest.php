<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Importer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Importer\Output\OutputWriter;

final class OutputWriterTest extends TestCase
{
    private string $directory = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/webcon-templates-output-writer-' . bin2hex(random_bytes(4));
        mkdir($this->directory, 0o700);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->directory);
        parent::tearDown();
    }

    #[Test]
    public function commitWritesFilesAndLockAtomicallyWithoutLeavingTempSiblings(): void
    {
        $lockFile = $this->directory . '/meta/import.lock.json';
        $writer = new OutputWriter($this->directory . '/out', $lockFile);
        $writer->write('nested/data.json', '{"ok":true}', OutputWriter::DATA, 'test');

        self::assertSame(1, $writer->commit());
        self::assertSame('{"ok":true}', file_get_contents($this->directory . '/out/nested/data.json'));
        self::assertFileExists($lockFile);
        self::assertSame(['data.json'], array_values(array_diff(scandir($this->directory . '/out/nested') ?: [], ['.', '..'])));
        self::assertSame(['import.lock.json'], array_values(array_diff(scandir($this->directory . '/meta') ?: [], ['.', '..'])));

        $lock = json_decode((string)file_get_contents($lockFile), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($lock);
        self::assertSame(hash('sha256', '{"ok":true}'), $lock['outputs']['nested/data.json'] ?? null);
    }

    #[Test]
    public function commitFailsExplicitlyWhenLockFileCannotBeWritten(): void
    {
        // Point lockFile at an existing directory so atomic rename cannot replace it.
        $lockDir = $this->directory . '/lock-is-a-directory';
        mkdir($lockDir, 0o700);

        $writer = new OutputWriter($this->directory . '/out', $lockDir);
        $writer->write('file.txt', 'hello', OutputWriter::DATA, 'test');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1792100903);
        $writer->commit();
    }

    #[Test]
    public function commitPreservesExistingFilePermissionsAcrossAtomicReplace(): void
    {
        $outputRoot = $this->directory . '/out';
        mkdir($outputRoot, 0o700);
        $target = $outputRoot . '/secret.css';
        file_put_contents($target, 'old');
        chmod($target, 0o600);
        clearstatcache(true, $target);
        self::assertSame(0o600, fileperms($target) & 0o777);

        $writer = new OutputWriter($outputRoot, $this->directory . '/import.lock.json');
        $writer->write('secret.css', 'updated', OutputWriter::BUILD, 'test');

        self::assertSame(1, $writer->commit());
        self::assertSame('updated', file_get_contents($target));
        clearstatcache(true, $target);
        self::assertSame(0o600, fileperms($target) & 0o777);
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            $child = $path . '/' . $entry;
            if (is_dir($child)) {
                $this->removeTree($child);
            } else {
                unlink($child);
            }
        }
        rmdir($path);
    }
}
