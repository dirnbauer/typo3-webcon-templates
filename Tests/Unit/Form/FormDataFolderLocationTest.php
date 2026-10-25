<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Command\PurgeFilesCommand;
use Webconsulting\WebconTemplates\Form\Storage\FormDataFolderStorageAdapter;

/**
 * The pure parts of the Forms module's storage locations and of the file
 * purge report (the adapter's permission and page lookups need TYPO3; the
 * lab check covers them, Architecture.md §3 "New forms").
 */
final class FormDataFolderLocationTest extends TestCase
{
    #[Test]
    public function onlyTheTenFormDataFoldersAreLocations(): void
    {
        foreach ([7920, 7923, 7929] as $uid) {
            self::assertTrue(FormDataFolderStorageAdapter::isFormDataFolderUid($uid), (string)$uid);
        }
        foreach ([0, 7000, 7002, 7900, 7910, 7919, 7930] as $uid) {
            self::assertFalse(FormDataFolderStorageAdapter::isFormDataFolderUid($uid), (string)$uid);
        }
    }

    #[Test]
    public function aLocationIsNamedAfterItsTemplate(): void
    {
        self::assertSame('Template: Odera (dental studio) › Form data', FormDataFolderStorageAdapter::label('Template: Odera (dental studio)', 'Form data', 7920));
        self::assertSame('Form data [7921]', FormDataFolderStorageAdapter::label('', '', 7921), 'a folder without a readable root still says which one it is');
    }

    #[Test]
    public function sizesReadLikeTheFileList(): void
    {
        self::assertSame('0 B', PurgeFilesCommand::size(0));
        self::assertSame('190 KB', PurgeFilesCommand::size(194934));
        self::assertSame('49.6 MB', PurgeFilesCommand::size(52009370));
    }
}
