<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use TYPO3\CMS\Form\Storage\Permission\DatabasePermissionChecker;
use TYPO3\CMS\Form\Storage\StorageAdapterInterface;
use Webconsulting\WebconTemplates\Form\Storage\FormDataFolderStorageAdapter;

final class FormDataFolderStorageAdapterTest extends TestCase
{
    #[Test]
    public function delegatesTheReadOnlyDecisionWhenAvailable(): void
    {
        $inner = $this->createMock(ReadOnlyAwareStorage::class);
        $inner->expects(self::exactly(2))->method('isReadOnly')
            ->willReturnMap([['database:12', true], ['database:93', false]]);
        $adapter = $this->decorate($inner);
        self::assertTrue($adapter->isReadOnly('database:12'));
        self::assertFalse($adapter->isReadOnly('database:93'));
    }

    #[Test]
    public function theDefaultStorageAllowsEditingUnlessItSaysOtherwise(): void
    {
        $inner = $this->createStub(StorageAdapterInterface::class);
        self::assertFalse($this->decorate($inner)->isReadOnly('database:12'));
    }

    private function decorate(StorageAdapterInterface $inner): FormDataFolderStorageAdapter
    {
        $permissions = (new \ReflectionClass(DatabasePermissionChecker::class))->newInstanceWithoutConstructor();

        return new FormDataFolderStorageAdapter($inner, $permissions, new NullLogger());
    }
}

/** The additional method in the form package used by WS Commerce. */
interface ReadOnlyAwareStorage extends StorageAdapterInterface
{
    public function isReadOnly(string $persistenceIdentifier): bool;
}
