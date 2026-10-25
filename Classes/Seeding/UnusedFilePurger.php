<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;

/**
 * Finds and deletes the files of a template's FAL folder
 * (fileadmin/webcon-templates/<slug>/, FalImporter) that nothing uses any more:
 * superseded fixtures a reseed replaced, images a removed element left behind.
 *
 * A file is in use while
 * - a sys_file_reference that is not deleted points at it, in any workspace (a
 *   workspace draft keeps its files), even when its parent record is gone
 *   (an orphan is kept rather than guessed about), or
 * - the reference index holds a soft reference to it (t3://file links in RTE
 *   text or a FlexForm) from a record other than sys_file / sys_file_metadata /
 *   sys_file_reference; the index lists no deleted records.
 * Deleted references do not count. Deleting goes through FAL
 * (ResourceStorage::deleteFile: file, sys_file row, metadata and processed
 * files). The element library and overview folders are not template folders
 * and are never scanned (overview/ belongs to the overview seeder).
 */
final readonly class UnusedFilePurger
{
    private const array OWN_TABLES = ['sys_file', 'sys_file_metadata', 'sys_file_reference'];

    public function __construct(
        private StorageRepository $storageRepository,
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @return array{folder: string, exists: bool, files: int, bytes: int, unused: list<File>, unusedBytes: int}
     */
    public function scan(string $slug): array
    {
        if (ReservedBlocks::rootUid($slug) === null) {
            throw new SeedingException(sprintf('Unknown template "%s".', $slug), 1792000901);
        }
        $storage = $this->storage();
        $identifier = '/' . FalImporter::FOLDER . '/' . $slug . '/';
        $result = ['folder' => FalImporter::STORAGE_UID . ':' . $identifier, 'exists' => false, 'files' => 0, 'bytes' => 0, 'unused' => [], 'unusedBytes' => 0];
        if (!$storage->hasFolder($identifier)) {
            return $result;
        }
        $result['exists'] = true;
        $files = $storage->getFilesInFolder($storage->getFolder($identifier), 0, 0, false, true);
        foreach ($files as $file) {
            $size = (int)$file->getSize();
            $result['files']++;
            $result['bytes'] += $size;
            if ($this->uses($file->getUid()) === 0) {
                $result['unused'][] = $file;
                $result['unusedBytes'] += $size;
            }
        }

        return $result;
    }

    /**
     * Deletes one file found by scan(), after checking once more that it is still
     * unused (an editor may have picked it in the meantime).
     */
    public function delete(File $file): bool
    {
        if ($this->uses($file->getUid()) !== 0) {
            return false;
        }

        return $file->getStorage()->deleteFile($file);
    }

    public function uses(int $fileUid): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder->getRestrictions()->removeAll();
        $references = $queryBuilder
            ->count('uid')
            ->from('sys_file_reference')
            ->where(
                $queryBuilder->expr()->eq('uid_local', $queryBuilder->createNamedParameter($fileUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchOne();

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_refindex');
        $softReferences = $queryBuilder
            ->count('hash')
            ->from('sys_refindex')
            ->where(
                $queryBuilder->expr()->eq('ref_table', $queryBuilder->createNamedParameter('sys_file')),
                $queryBuilder->expr()->eq('ref_uid', $queryBuilder->createNamedParameter($fileUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->notIn('tablename', $queryBuilder->createNamedParameter(self::OWN_TABLES, Connection::PARAM_STR_ARRAY)),
            )
            ->executeQuery()
            ->fetchOne();

        return (is_numeric($references) ? (int)$references : 0) + (is_numeric($softReferences) ? (int)$softReferences : 0);
    }

    private function storage(): ResourceStorage
    {
        $storage = $this->storageRepository->findByUid(FalImporter::STORAGE_UID);
        if ($storage === null) {
            throw new SeedingException(sprintf('File storage %d does not exist.', FalImporter::STORAGE_UID), 1792000902);
        }

        return $storage;
    }
}
