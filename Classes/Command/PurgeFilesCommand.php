<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\CMS\Core\Resource\File;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;
use Webconsulting\WebconTemplates\Seeding\UnusedFilePurger;

/**
 * Deletes the files in fileadmin/webcon-templates/<slug>/ that no live record
 * uses (UnusedFilePurger: no sys_file_reference that is not deleted, no soft
 * reference), through the FAL API, and reports counts and sizes:
 *
 *     typo3 webcon-templates:files:purge --all --dry-run          # first: what would go
 *     typo3 webcon-templates:files:purge --all
 *     typo3 webcon-templates:files:purge --template=odera -v      # -v lists the files
 *     typo3 webcon-templates:files:purge --all --allow-production       # Production, after the dry run
 *
 * Deletes nothing in the Production context unless --allow-production (a dry
 * run needs no flag). Takes the seeder's
 * lock, so it never runs while a seed imports files it has not referenced yet.
 * A seed run afterwards plans 0 changes (it reuses files by sha1 and imports
 * again only what a site definition still needs).
 */
#[AsCommand(
    name: 'webcon-templates:files:purge',
    description: 'Delete the files of the template sites\' FAL folders (fileadmin/webcon-templates/<slug>/) that no live record uses.',
)]
final class PurgeFilesCommand extends Command
{
    public function __construct(
        private readonly UnusedFilePurger $purger,
        private readonly LockFactory $lockFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('template', 't', InputOption::VALUE_REQUIRED, 'Template slug: ' . implode(', ', ReservedBlocks::slugs()))
            ->addOption('all', null, InputOption::VALUE_NONE, 'All ten template folders')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report what would be deleted; delete nothing (run this first)')
            ->addOption('allow-production', null, InputOption::VALUE_NONE, 'Delete even in the Production application context (a dry run needs no flag)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $templateOption = $input->getOption('template');
        $template = is_string($templateOption) ? trim($templateOption) : '';
        $all = (bool)$input->getOption('all');
        $dryRun = (bool)$input->getOption('dry-run');

        if (($template !== '') === $all) {
            $io->error('Pass exactly one of --template=<slug> or --all.');
            return Command::INVALID;
        }
        if ($template !== '' && ReservedBlocks::rootUid($template) === null) {
            $io->error(sprintf('Unknown template "%s". Templates: %s.', $template, implode(', ', ReservedBlocks::slugs())));
            return Command::INVALID;
        }
        // A dry run only reads (and lets FAL index files it finds), so it needs no flag.
        if (!$dryRun && Environment::getContext()->isProduction() && !$input->getOption('allow-production')) {
            $io->error('Refusing to delete files in the Production application context. Run with --dry-run first, then pass --allow-production if you mean it.');
            return Command::FAILURE;
        }

        Bootstrap::initializeBackendAuthentication();
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof CommandLineUserAuthentication || !$backendUser->isAdmin()) {
            $io->error('No CLI admin backend user (_cli_) available.');
            return Command::FAILURE;
        }
        $backendUser->setTemporaryWorkspace(0);

        $locker = $this->lockFactory->createLocker(SeedSiteCommand::LOCK_ID, LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK);
        try {
            $acquired = $locker->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK);
        } catch (LockAcquireWouldBlockException) {
            $acquired = false;
        }
        if (!$acquired) {
            $io->note('A seed run holds the lock; waiting for it to finish …');
            $locker->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE);
        }

        try {
            return $this->purge($io, $template !== '' ? [$template] : ReservedBlocks::slugs(), $dryRun);
        } finally {
            $locker->release();
        }
    }

    /**
     * @param list<string> $slugs
     */
    private function purge(SymfonyStyle $io, array $slugs, bool $dryRun): int
    {
        $rows = [];
        $total = ['files' => 0, 'bytes' => 0, 'unused' => 0, 'unusedBytes' => 0, 'deleted' => 0, 'deletedBytes' => 0, 'kept' => 0];
        $failed = false;
        foreach ($slugs as $slug) {
            try {
                $scan = $this->purger->scan($slug);
            } catch (SeedingException $exception) {
                $io->error(sprintf('%s: %s', $slug, $exception->getMessage()));
                $failed = true;
                continue;
            }
            $deleted = 0;
            $deletedBytes = 0;
            $kept = 0;
            foreach ($scan['unused'] as $file) {
                // Read before deleting: a deleted File refuses getSize().
                $size = (int)$file->getSize();
                if ($io->isVerbose()) {
                    $io->writeln(sprintf('  %s %s (%s)', $dryRun ? 'would delete' : 'delete', $file->getIdentifier(), self::size($size)));
                }
                if ($dryRun) {
                    continue;
                }
                if ($this->deleteFile($io, $file)) {
                    $deleted++;
                    $deletedBytes += $size;
                } else {
                    $kept++;
                }
            }
            $rows[] = [
                $slug,
                $scan['exists'] ? (string)$scan['files'] : 'no folder',
                self::size($scan['bytes']),
                (string)count($scan['unused']),
                self::size($scan['unusedBytes']),
                $dryRun ? '-' : (string)$deleted,
            ];
            $total['files'] += $scan['files'];
            $total['bytes'] += $scan['bytes'];
            $total['unused'] += count($scan['unused']);
            $total['unusedBytes'] += $scan['unusedBytes'];
            $total['deleted'] += $deleted;
            $total['deletedBytes'] += $deletedBytes;
            $total['kept'] += $kept;
        }
        $rows[] = ['all', (string)$total['files'], self::size($total['bytes']), (string)$total['unused'], self::size($total['unusedBytes']), $dryRun ? '-' : (string)$total['deleted']];

        $io->table(['Template', 'Files', 'Size', 'Unused', 'Unused size', 'Deleted'], $rows);
        if ($dryRun) {
            $io->writeln(sprintf('Dry run: %d unused file(s), %s, would be deleted; nothing was changed.', $total['unused'], self::size($total['unusedBytes'])));
        } else {
            $io->writeln(sprintf('Deleted %d unused file(s), %s.%s', $total['deleted'], self::size($total['deletedBytes']), $total['kept'] > 0 ? sprintf(' %d kept: in use again or not deletable (see above).', $total['kept']) : ''));
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    private function deleteFile(SymfonyStyle $io, File $file): bool
    {
        try {
            if ($this->purger->delete($file)) {
                return true;
            }
            $io->warning(sprintf('%s is in use again; kept.', $file->getIdentifier()));
        } catch (\Exception $exception) {
            // FAL's own exceptions (permissions, missing file, driver errors)
            $io->warning(sprintf('%s could not be deleted: %s', $file->getIdentifier(), $exception->getMessage()));
        }

        return false;
    }

    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => sprintf('%.1f MB', $bytes / 1048576),
            $bytes >= 1024 => sprintf('%d KB', (int)round($bytes / 1024)),
            default => sprintf('%d B', $bytes),
        };
    }
}
