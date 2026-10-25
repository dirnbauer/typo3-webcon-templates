<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;

/**
 * Brings fixture files into FAL: storage 1, folder webcon-templates/<slug>/.
 *
 * A file with the same content (sha1) in that folder is reused. A new one is
 * copied to a temporary file first and added from there with
 * removeOriginal = false, so the shipped fixture is never moved. The file's
 * metadata (alternative, title) is set once, when the file is first added;
 * editors may change it afterwards.
 */
final class FalImporter
{
    public const int STORAGE_UID = 1;
    public const string FOLDER = 'webcon-templates';

    /** @var array<string, string> src => sha1 */
    private array $sha1 = [];

    public function __construct(
        private readonly StorageRepository $storageRepository,
        private readonly ResourceFactory $resourceFactory,
        private readonly ConnectionPool $connectionPool,
    ) {}

    public function sha1(string $src): string
    {
        if (!isset($this->sha1[$src])) {
            $hash = sha1_file($this->absolutePath($src));
            if ($hash === false) {
                throw new SeedingException(sprintf('Cannot read fixture file %s.', $src), 1792000501);
            }
            $this->sha1[$src] = $hash;
        }

        return $this->sha1[$src];
    }

    public function folderIdentifier(string $slug): string
    {
        return sprintf('%d:/%s/%s/', self::STORAGE_UID, self::FOLDER, $slug);
    }

    /**
     * @return array{file: File, imported: bool}
     */
    public function import(string $src, string $slug, ?string $alternative, ?string $title): array
    {
        $sha1 = $this->sha1($src);
        $existing = $this->findBySha1($slug, $sha1) ?? $this->findSanitizedSvg($src, $slug);
        if ($existing !== null) {
            return ['file' => $existing, 'imported' => false];
        }

        $storage = $this->storage();
        $folder = $this->folder($storage, $slug);
        $temporary = GeneralUtility::tempnam('webcon-templates-');
        try {
            if (!copy($this->absolutePath($src), $temporary)) {
                throw new SeedingException(sprintf('Cannot copy fixture file %s to %s.', $src, $temporary), 1792000502);
            }
            $file = $storage->addFile($temporary, $folder, basename($src), DuplicationBehavior::RENAME, false);
        } finally {
            GeneralUtility::unlink_tempfile($temporary);
        }

        $metadata = array_filter(['alternative' => $alternative, 'title' => $title], static fn (?string $value): bool => $value !== null && $value !== '');
        if ($metadata !== []) {
            $file->getMetaData()->add($metadata)->save();
        }

        return ['file' => $file, 'imported' => true];
    }

    /**
     * Deletes the files of the site's folder that no file reference points to
     * any more (deleted references included), then the folder when it is empty.
     *
     * @return int the number of files deleted
     */
    public function purgeUnreferenced(string $slug): int
    {
        $storage = $this->storage();
        $identifier = '/' . self::FOLDER . '/' . $slug . '/';
        if (!$storage->hasFolder($identifier)) {
            return 0;
        }
        $folder = $storage->getFolder($identifier);
        $deleted = 0;
        foreach ($storage->getFilesInFolder($folder) as $file) {
            if ($this->referenceCount($file->getUid()) === 0) {
                $storage->deleteFile($file);
                $deleted++;
            }
        }
        // The site's folder, then the shared parent, when nothing is left in them.
        foreach ([$identifier, '/' . self::FOLDER . '/'] as $folderIdentifier) {
            if (!$storage->hasFolder($folderIdentifier)) {
                continue;
            }
            $emptyFolder = $storage->getFolder($folderIdentifier);
            if ($storage->getFilesInFolder($emptyFolder, 0, 0, false) === [] && $storage->getFoldersInFolder($emptyFolder, 0, 0, false) === []) {
                $storage->deleteFolder($emptyFolder);
            }
        }

        return $deleted;
    }

    public function absolutePath(string $src): string
    {
        $absolute = str_starts_with($src, 'EXT:') ? GeneralUtility::getFileAbsFileName($src) : '';
        if ($absolute === '' || !is_file($absolute)) {
            throw new SeedingException(sprintf('Fixture file %s not found.', $src), 1792000503);
        }

        return $absolute;
    }

    private function findBySha1(string $slug, string $sha1): ?File
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file');
        $queryBuilder->getRestrictions()->removeAll();
        $uid = $queryBuilder
            ->select('uid')
            ->from('sys_file')
            ->where(
                $queryBuilder->expr()->eq('storage', $queryBuilder->createNamedParameter(self::STORAGE_UID, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sha1', $queryBuilder->createNamedParameter($sha1)),
                $queryBuilder->expr()->eq('missing', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->like(
                    'identifier',
                    $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards('/' . self::FOLDER . '/' . $slug . '/') . '%')
                ),
            )
            ->orderBy('uid')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return is_numeric($uid) ? $this->resourceFactory->getFileObject((int)$uid) : null;
    }

    /**
     * TYPO3 sanitizes an SVG while adding it, so the stored file's sha1 never
     * matches the fixture and findBySha1() misses it; every reseed then added
     * another _NN copy. Fixture names are content-addressed
     * (<slug>-<role>-<sha8>.svg), so the file of the same name is the same source.
     */
    private function findSanitizedSvg(string $src, string $slug): ?File
    {
        if (strtolower(pathinfo($src, PATHINFO_EXTENSION)) !== 'svg') {
            return null;
        }
        $identifier = '/' . self::FOLDER . '/' . $slug . '/' . basename($src);
        $storage = $this->storage();
        $file = $storage->hasFile($identifier) ? $storage->getFile($identifier) : null;

        return $file instanceof File ? $file : null;
    }

    private function referenceCount(int $fileUid): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder->getRestrictions()->removeAll();
        $count = $queryBuilder
            ->count('uid')
            ->from('sys_file_reference')
            ->where($queryBuilder->expr()->eq('uid_local', $queryBuilder->createNamedParameter($fileUid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();

        return is_numeric($count) ? (int)$count : 0;
    }

    private function storage(): ResourceStorage
    {
        $storage = $this->storageRepository->findByUid(self::STORAGE_UID);
        if ($storage === null) {
            throw new SeedingException(sprintf('File storage %d does not exist.', self::STORAGE_UID), 1792000504);
        }

        return $storage;
    }

    private function folder(ResourceStorage $storage, string $slug): Folder
    {
        $folder = $storage->getRootLevelFolder(false);
        foreach ([self::FOLDER, $slug] as $segment) {
            $folder = $folder->hasFolder($segment) ? $folder->getSubfolder($segment) : $folder->createFolder($segment);
        }

        return $folder;
    }
}
