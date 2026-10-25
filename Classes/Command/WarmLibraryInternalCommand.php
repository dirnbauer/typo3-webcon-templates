<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Command;

use Doctrine\DBAL\ParameterType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;
use TYPO3\CMS\Core\Cache\Backend\TaggableBackendInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconTemplates\Frontend\LibraryPreviewUrl;
use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;

/**
 * Warms the element library previews of the ten template sites from inside
 * the web container, past the basic auth that guards the public URL (where
 * desiderio:library:warm gets 401):
 *
 *     typo3 webcon-templates:library:warm-internal                      # all ten sites
 *     typo3 webcon-templates:library:warm-internal --site=template-odera -v
 *
 * It starts PHP's built-in server on 127.0.0.1 (php -S, document root public/,
 * a router that marks every request HTTPS and hands it to public/index.php),
 * requests each live record of each site's library folder at the URL the
 * Visual Editor's "+" panel uses (LibraryPreviewUrl = Desiderio's
 * PreviewUrlBuilder) with the site's own Host header, and stops the server.
 *
 * The page cache entries are the ones Apache-served requests hit: TYPO3 keys
 * the page cache by page id, page type, the cHash-relevant query arguments,
 * the site and its configured language base (not the request's scheme or
 * host), the frontend groups (none) and the TypoScript condition results
 * (Architecture.md §7, "Warming in production"). Run it with the web server's
 * user and environment (same TYPO3_CONTEXT, so the same base variant); the
 * child server gets this process's TYPO3_CONTEXT. Afterwards the command counts
 * the page cache entries tagged with each library folder.
 */
#[AsCommand(
    name: 'webcon-templates:library:warm-internal',
    description: 'Prerender the template sites\' element library previews into the page cache through a local PHP built-in server (no public URL, no basic auth).',
)]
final class WarmLibraryInternalCommand extends Command
{
    private const string ROUTER_FILE = 'transient/webcon-templates-warm-router.php';

    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly ConnectionPool $connectionPool,
        private readonly LibraryPreviewUrl $previewUrl,
        private readonly RequestFactory $requestFactory,
        private readonly CacheManager $cacheManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('site', 's', InputOption::VALUE_REQUIRED, 'Only this template site (identifier template-<slug>)')
            ->addOption('port', 'p', InputOption::VALUE_REQUIRED, 'Port of the built-in server on 127.0.0.1', '8099')
            ->addOption('php', null, InputOption::VALUE_REQUIRED, 'PHP binary for the built-in server', PHP_BINARY)
            ->addOption('memory-limit', null, InputOption::VALUE_REQUIRED, 'memory_limit of the built-in server', '1G')
            ->addOption('timeout', null, InputOption::VALUE_REQUIRED, 'Seconds per preview request (a cold first render may build caches)', '300');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $siteOption = $input->getOption('site');
        $sites = $this->sites(is_string($siteOption) ? trim($siteOption) : '', $io);
        if ($sites === null) {
            return Command::INVALID;
        }
        if ($sites === []) {
            $io->warning('No template site with an element library (elementLibrary.storagePid) found.');
            return Command::SUCCESS;
        }

        $port = self::intOption($input, 'port', 8099);
        $timeout = self::intOption($input, 'timeout', 300);
        $php = is_string($input->getOption('php')) ? $input->getOption('php') : PHP_BINARY;
        $memoryLimit = is_string($input->getOption('memory-limit')) ? $input->getOption('memory-limit') : '1G';
        if ($port < 1024 || $port > 65535 || self::portOpen($port)) {
            $io->error(sprintf('Port %d is not free on 127.0.0.1 (or not a port above 1023); pass --port.', $port));
            return Command::FAILURE;
        }

        $router = $this->writeRouter();
        $server = new Process(
            [$php, '-d', 'memory_limit=' . $memoryLimit, '-S', '127.0.0.1:' . $port, '-t', Environment::getPublicPath(), $router],
            Environment::getProjectPath(),
            ['TYPO3_CONTEXT' => (string)Environment::getContext()],
        );
        $server->setTimeout(null);
        $server->start();
        try {
            if (!self::waitForPort($port, $server)) {
                $io->error(sprintf('The built-in server did not start on 127.0.0.1:%d: %s', $port, trim($server->getErrorOutput() . ' ' . $server->getOutput())));
                return Command::FAILURE;
            }
            $io->writeln(sprintf('Built-in server on 127.0.0.1:%d (TYPO3_CONTEXT %s), %d site(s)', $port, (string)Environment::getContext(), count($sites)));

            return $this->warm($io, $sites, $port, $timeout);
        } finally {
            $server->stop(5);
            @unlink($router);
        }
    }

    /**
     * @param list<array{site: Site, storagePid: int}> $sites
     */
    private function warm(SymfonyStyle $io, array $sites, int $port, int $timeout): int
    {
        $rows = [];
        $failures = [];
        $pagesCache = $this->cacheManager->getCache('pages')->getBackend();
        foreach ($sites as ['site' => $site, 'storagePid' => $storagePid]) {
            $records = $this->records($storagePid);
            $warmed = 0;
            $seconds = 0.0;
            foreach ($records as $cType => $uid) {
                $url = $this->previewUrl->build($site, $uid);
                [$status, $time] = $this->request($url, $port, $timeout);
                $seconds += $time;
                $ok = $status === 200;
                $warmed += (int)$ok;
                if (!$ok) {
                    $failures[] = sprintf('%s %s: HTTP %s (%s)', $site->getIdentifier(), $cType, $status === 0 ? 'error' : (string)$status, $url);
                }
                if ($io->isVerbose()) {
                    $io->writeln(sprintf('  %s %s %s %.2f s%s', $ok ? '<info>OK</info>  ' : '<error>FAIL</error>', $site->getIdentifier(), $cType, $time, $io->isVeryVerbose() ? ' ' . $url : ''));
                }
            }
            $cached = $pagesCache instanceof TaggableBackendInterface ? (string)count($pagesCache->findIdentifiersByTag('pageId_' . $storagePid)) : '?';
            $rows[] = [$site->getIdentifier(), (string)$storagePid, (string)count($records), (string)$warmed, (string)(count($records) - $warmed), sprintf('%.1f s', $seconds), $cached];
        }

        $io->table(['Site', 'Folder', 'Records', 'Warmed', 'Failed', 'Time', 'Page cache entries (tag pageId_<folder>)'], $rows);
        foreach (array_slice($failures, 0, 20) as $failure) {
            $io->warning($failure);
        }

        return $failures === [] ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @return array{int, float} HTTP status (0 = no response) and seconds
     */
    private function request(string $url, int $port, int $timeout): array
    {
        $parts = parse_url($url);
        $host = (string)($parts['host'] ?? '');
        $internal = sprintf('http://127.0.0.1:%d%s%s', $port, $parts['path'] ?? '/', isset($parts['query']) ? '?' . $parts['query'] : '');
        $start = microtime(true);
        try {
            $response = $this->requestFactory->request($internal, 'GET', [
                'headers' => ['Host' => isset($parts['port']) ? $host . ':' . $parts['port'] : $host, 'User-Agent' => 'webcon-templates library:warm-internal'],
                'timeout' => $timeout,
                'http_errors' => false,
                'allow_redirects' => false,
                // Never through an HTTP proxy configured for outgoing requests.
                'proxy' => '',
            ]);
            $status = $response->getStatusCode();
        } catch (\Throwable) {
            $status = 0;
        }

        return [$status, microtime(true) - $start];
    }

    /**
     * The template sites with a library folder, in the order of the templates.
     *
     * @return list<array{site: Site, storagePid: int}>|null null when --site names no template site
     */
    private function sites(string $only, SymfonyStyle $io): ?array
    {
        $identifiers = array_map(static fn (string $slug): string => 'template-' . $slug, ReservedBlocks::slugs());
        if ($only !== '' && !in_array($only, $identifiers, true)) {
            $io->error(sprintf('"%s" is not a template site. Sites: %s.', $only, implode(', ', $identifiers)));
            return null;
        }
        $sites = [];
        foreach ($only !== '' ? [$only] : $identifiers as $identifier) {
            try {
                $site = $this->siteFinder->getSiteByIdentifier($identifier);
            } catch (SiteNotFoundException) {
                $io->note(sprintf('%s: no site configuration, skipped.', $identifier));
                continue;
            }
            $storagePid = $site->getSettings()->get('elementLibrary.storagePid', 0);
            if (is_numeric($storagePid) && (int)$storagePid > 0) {
                $sites[] = ['site' => $site, 'storagePid' => (int)$storagePid];
            }
        }

        return $sites;
    }

    /**
     * The live library records of a folder, CType => uid (the records the
     * panel lists; Desiderio's PreviewWarmer reads the same rows).
     *
     * @return array<string, int>
     */
    private function records(int $storagePid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $rows = $queryBuilder
            ->select('uid', 'CType')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($storagePid, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchAllAssociative();
        $records = [];
        foreach ($rows as $row) {
            if (is_string($row['CType'] ?? null) && is_numeric($row['uid'] ?? null)) {
                $records[$row['CType']] = (int)$row['uid'];
            }
        }

        return $records;
    }

    /**
     * PHP's built-in server sets neither HTTPS nor port 443; the site bases are
     * https, and TYPO3 reads the scheme from $_SERVER. The router is written
     * for this run only (var/transient) and removed afterwards.
     */
    private function writeRouter(): string
    {
        $file = Environment::getVarPath() . '/' . self::ROUTER_FILE;
        $code = "<?php\n"
            . "// Written by webcon-templates:library:warm-internal for one run (php -S router): every request is HTTPS, as behind the proxy.\n"
            . "\$_SERVER['HTTPS'] = 'on';\n"
            . "\$_SERVER['SERVER_PORT'] = '443';\n"
            . 'require ' . var_export(Environment::getPublicPath() . '/index.php', true) . ";\n";
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        file_put_contents($file, $code);

        return $file;
    }

    private static function waitForPort(int $port, Process $server): bool
    {
        for ($i = 0; $i < 100; $i++) {
            if (self::portOpen($port)) {
                return true;
            }
            if (!$server->isRunning()) {
                return false;
            }
            usleep(100000);
        }

        return false;
    }

    private static function portOpen(int $port): bool
    {
        $socket = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.2);
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }

    private static function intOption(InputInterface $input, string $name, int $default): int
    {
        $value = $input->getOption($name);

        return is_numeric($value) ? (int)$value : $default;
    }
}
