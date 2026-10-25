<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconTemplates\Seeding\Definition\SeedOptions;
use Webconsulting\WebconTemplates\Seeding\Definition\SiteDefinition;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\Run\SeedReport;
use Webconsulting\WebconTemplates\Seeding\Run\SeedRun;

/**
 * Entry point of the seeder (Architecture.md section 7). The caller (the
 * seed command) holds the exclusive seed lock and has initialised the CLI
 * backend user in the live workspace.
 */
final class SiteSeeder
{
    public function __construct(
        private readonly TcaSchemaFactory $tcaSchemaFactory,
        private readonly IdentityMapStore $store,
        private readonly DatabaseRecordState $state,
        private readonly FalImporter $fal,
        private readonly DataHandlerExecutor $executor,
        private readonly SiteFlattener $flattener,
        private readonly SiteFinder $siteFinder,
        private readonly ReferenceIndex $referenceIndex,
        private readonly CacheManager $cacheManager,
        private readonly ReservationService $reservation,
        // Nullable: a dependency-injection container compiled before this argument existed still builds the seeder.
        private readonly ?FormDefinitionSeeder $forms = null,
    ) {}

    /**
     * Pages in the reserved range nobody owns; a non-empty list stops every run.
     *
     * @return list<string>
     */
    public function foreignReservedPages(): array
    {
        return $this->reservation->foreignPages();
    }

    public function reserve(bool $dryRun): SeedReport
    {
        $report = new SeedReport('@reserved', $dryRun);
        $this->reservation->ensure($report, $dryRun);

        return $report;
    }

    public function seed(SiteDefinition $site, SeedOptions $options): SeedReport
    {
        if ($options->remove) {
            throw new SeedingException('Use remove() to remove a site.', 1792000801);
        }
        $report = new SeedReport($site->slug, $options->dryRun);
        $this->run($site->slug, $site->rootUid, $site, $options, $report);

        return $report;
    }

    /**
     * Removes what the identity map holds for the site: records are deleted
     * (hard with purge), the reserved pages become hidden placeholders again.
     */
    public function remove(string $slug, SeedOptions $options): SeedReport
    {
        if (!$options->remove) {
            throw new SeedingException('remove() needs SeedOptions::$remove.', 1792000802);
        }
        $report = new SeedReport($slug, $options->dryRun);
        $this->run($slug, ReservedBlocks::rootUid($slug) ?? 0, null, $options, $report);

        return $report;
    }

    private function run(string $slug, int $rootUid, ?SiteDefinition $site, SeedOptions $options, SeedReport $report): void
    {
        (new SeedRun(
            $slug,
            $rootUid,
            $site,
            $options,
            $report,
            $this->tcaSchemaFactory,
            $this->store,
            $this->state,
            $this->fal,
            $this->executor,
            $this->flattener,
            $this->siteFinder,
            $this->referenceIndex,
            $this->cacheManager,
            $this->reservation,
            $this->forms,
        ))->execute();
    }
}
