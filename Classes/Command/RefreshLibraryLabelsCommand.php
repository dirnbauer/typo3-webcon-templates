<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Cache\CacheManager;

/**
 * Makes an edited `Resources/Private/Language/Library/<snake>.xlf` (or its
 * `de.` twin) show in the Visual Editor's element library:
 *
 *     ddev typo3 webcon-templates:library:refresh
 *     ddev typo3 desiderio:library:warm --site=template-<slug>    # optional
 *
 * Two caches keep the old texts (Documentation/Developer/AddingATemplate.md
 * §14, trap index). TYPO3's `l10n` cache keys a parsed label file by its path,
 * language and domain, not by its mtime, so an edit stays invisible. Desiderio's
 * search index (`desiderio_library`) does key by the labels file's mtime, but it
 * is rebuilt from the l10n texts: the first panel search after the edit stores
 * the stale texts under the new key, and flushing l10n alone then leaves that
 * index behind. This command flushes exactly these two (both live in the group
 * "system", so `cache:flush -g system` works too, with more collateral); no
 * page cache is touched, the previews do not print the labels. A cache that
 * is not configured (Desiderio not installed) is skipped.
 */
#[AsCommand(
    name: 'webcon-templates:library:refresh',
    description: 'Flush the l10n and desiderio_library caches so edited element library labels (Language/Library/*.xlf) show in the Visual Editor.',
)]
final class RefreshLibraryLabelsCommand extends Command
{
    /** Flush order: the label texts first, then the index built from them. */
    public const array CACHES = ['l10n', 'desiderio_library'];

    public function __construct(
        private readonly CacheManager $cacheManager,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        foreach (self::CACHES as $identifier) {
            if (!$this->cacheManager->hasCache($identifier)) {
                $io->writeln(sprintf('skipped %s (not configured)', $identifier));
                continue;
            }
            $this->cacheManager->getCache($identifier)->flush();
            $io->writeln(sprintf('flushed %s', $identifier));
        }
        $io->success('Element library labels refreshed. Warm the previews and the index with desiderio:library:warm --site=template-<slug> if you like.');
        return Command::SUCCESS;
    }
}
