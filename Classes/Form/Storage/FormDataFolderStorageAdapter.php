<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Storage;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Form\Domain\DTO\FormData;
use TYPO3\CMS\Form\Domain\DTO\SearchCriteria;
use TYPO3\CMS\Form\Domain\DTO\StorageContext;
use TYPO3\CMS\Form\Domain\ValueObject\FormIdentifier;
use TYPO3\CMS\Form\Storage\DatabaseStorageAdapter;
use TYPO3\CMS\Form\Storage\Permission\DatabasePermissionChecker;
use TYPO3\CMS\Form\Storage\StorageAdapterInterface;
use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;

/**
 * The templates' "Form data" folders (7920-7929) as storage locations of core's
 * database form storage, so a form created in the Forms module can land where a
 * template site offers it (Architecture.md §3, forms storage, "New forms").
 *
 * Core's DatabaseStorageAdapter (TYPO3 14.3) offers a single location, the root
 * level ("0"), and writes every new record to pid 0, although the wizard renders
 * a location select for every location an adapter lists and the persistence
 * manager hands the chosen one to write() (StorageContext::$pid). This decorator
 * replaces core's adapter in the adapter chain (same type "database", same
 * priority; every other call goes to core):
 *
 * - getFormManagerOptions(): core's location first (the wizard's default stays
 *   the root level, which every non-template site offers), then each Form data
 *   folder that exists and that the editor may write to (core's own
 *   DatabasePermissionChecker: table access, web mount, page access), labelled
 *   "<template root title> › <folder title>";
 * - isAllowedStorageLocation(): core's answer, or such a folder;
 * - write() of a NEW form with a folder as location: core creates the record
 *   (at pid 0, through its persistence guard), then a DataHandler "move"
 *   command puts it into the folder, the same command the seeder uses (core
 *   guards create, update and delete of form_definition, not move). The
 *   duplicate action takes the same path.
 *
 * Template sites offer exactly the definitions in their folder
 * (TemplateFormGuard), so a form created there appears in that site's Form
 * element at once. Without this class the Forms module still works as core's.
 */
#[AsDecorator(decorates: DatabaseStorageAdapter::class)]
final readonly class FormDataFolderStorageAdapter implements StorageAdapterInterface
{
    private const string TABLE = 'form_definition';

    public function __construct(
        #[AutowireDecorated]
        private StorageAdapterInterface $inner,
        private DatabasePermissionChecker $permissionChecker,
        private LoggerInterface $logger,
    ) {}

    public function getLabel(): string
    {
        return $this->inner->getLabel();
    }

    public function getDescription(): string
    {
        return $this->inner->getDescription();
    }

    public function getIconIdentifier(): string
    {
        return $this->inner->getIconIdentifier();
    }

    public function getTypeIdentifier(): string
    {
        return $this->inner->getTypeIdentifier();
    }

    public function supports(string $identifier): bool
    {
        return $this->inner->supports($identifier);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getFormManagerOptions(): array
    {
        $options = $this->inner->getFormManagerOptions();
        if ($options === []) {
            // Core offers no database storage to this editor at all; neither do we.
            return [];
        }
        $locations = is_array($options['allowedStorageLocations'] ?? null) ? array_values($options['allowedStorageLocations']) : [];
        foreach ($this->folders() as $uid => $label) {
            $locations[] = ['value' => (string)$uid, 'label' => $label];
        }
        $options['allowedStorageLocations'] = $locations;

        return $options;
    }

    public function isAccessible(): bool
    {
        return $this->inner->isAccessible();
    }

    public function isReadOnly(string $persistenceIdentifier): bool
    {
        return self::readOnlyFor($this->inner, $persistenceIdentifier);
    }

    // The interface itself differs between Core and WapplerSystems.
    // Check the concrete adapter for the optional read-only decision.
    private static function readOnlyFor(object $adapter, string $identifier): bool
    {
        $check = [$adapter, 'isReadOnly'];

        return is_callable($check) && $check($identifier);
    }

    public function getPriority(): int
    {
        return $this->inner->getPriority();
    }

    public function read(FormIdentifier $identifier, ?ServerRequestInterface $request = null): FormData
    {
        return $this->inner->read($identifier, $request);
    }

    public function write(FormIdentifier $identifier, FormData $data, ?StorageContext $context = null): FormIdentifier
    {
        $folder = $context->pid ?? 0;
        if (!self::isFormDataFolderUid($folder) || $this->inner->exists($identifier) || !isset($this->folders()[$folder])) {
            return $this->inner->write($identifier, $data, $context);
        }

        $created = $this->inner->write($identifier, $data, $context);
        $this->moveIntoFolder((int)$created->identifier, $folder);

        return $created;
    }

    public function delete(FormIdentifier $identifier): void
    {
        $this->inner->delete($identifier);
    }

    public function exists(FormIdentifier $identifier): bool
    {
        return $this->inner->exists($identifier);
    }

    public function existsByFormIdentifier(string $formIdentifier): bool
    {
        return $this->inner->existsByFormIdentifier($formIdentifier);
    }

    public function findAll(SearchCriteria $criteria): array
    {
        return $this->inner->findAll($criteria);
    }

    public function getUniquePersistenceIdentifier(string $formIdentifier, string $storageLocation): string
    {
        return $this->inner->getUniquePersistenceIdentifier($formIdentifier, $storageLocation);
    }

    public function isAllowedStorageLocation(string $storageLocation): bool
    {
        if ($this->inner->isAllowedStorageLocation($storageLocation)) {
            return true;
        }

        return MathUtility::canBeInterpretedAsInteger($storageLocation) && isset($this->folders()[(int)$storageLocation]);
    }

    public function isAllowedPersistenceIdentifier(string $persistenceIdentifier): bool
    {
        return $this->inner->isAllowedPersistenceIdentifier($persistenceIdentifier);
    }

    public static function isFormDataFolderUid(int $uid): bool
    {
        return in_array($uid, ReservedBlocks::formDataUids(), true);
    }

    /**
     * The Form data folders this editor may create forms in, uid => label, in
     * the order of the templates (Architecture.md §2).
     *
     * @return array<int, string>
     */
    private function folders(): array
    {
        $folders = [];
        foreach (ReservedBlocks::formDataUids() as $uid) {
            $folder = BackendUtility::getRecord('pages', $uid, 'uid,pid,title');
            if ($folder === null || !$this->permissionChecker->hasWritePermission($uid)) {
                continue;
            }
            $root = BackendUtility::getRecord('pages', (int)$folder['pid'], 'title');
            $folders[$uid] = self::label(is_scalar($root['title'] ?? null) ? (string)$root['title'] : '', is_scalar($folder['title']) ? (string)$folder['title'] : '', $uid);
        }

        return $folders;
    }

    public static function label(string $rootTitle, string $folderTitle, int $uid): string
    {
        $folderTitle = $folderTitle !== '' ? $folderTitle : ReservedBlocks::FORM_DATA_TITLE;

        return $rootTitle !== '' ? sprintf('%s › %s', $rootTitle, $folderTitle) : sprintf('%s [%d]', $folderTitle, $uid);
    }

    private function moveIntoFolder(int $uid, int $folder): void
    {
        if ($uid <= 0) {
            return;
        }
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], [self::TABLE => [$uid => ['move' => $folder]]]);
        $dataHandler->process_cmdmap();
        $row = BackendUtility::getRecord(self::TABLE, $uid, 'pid');
        if ($dataHandler->errorLog !== [] || $row === null || (int)$row['pid'] !== $folder) {
            // The form exists and works at the root level; the editor can still move it (List module).
            $this->logger->warning('A new form definition could not be moved into its Form data folder; it stays at the root level.', [
                'uid' => $uid,
                'folder' => $folder,
                'errors' => $dataHandler->errorLog,
            ]);
        }
    }
}
