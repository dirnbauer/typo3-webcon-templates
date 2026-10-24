<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconTemplates\Seeding\Definition\SiteDefinition;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\Exception\ValidationException;

/**
 * Reads Resources/Private/Data/Sites/<slug>.json, validates it against
 * _schema.json and the seeder's own rules, and returns the definition.
 */
final class SiteDefinitionLoader
{
    public const string DIRECTORY = 'EXT:webcon_templates/Resources/Private/Data/Sites/';
    public const string SCHEMA = '_schema.json';
    public const string SCRATCH_SLUG = '_scratch';

    public function __construct(
        private readonly JsonSchemaValidator $validator,
        private readonly SiteDefinitionFactory $factory,
    ) {}

    public function load(string $slug, bool $scratch = false): SiteDefinition
    {
        if (preg_match('/^_?[a-z][a-z0-9-]*$/', $slug) !== 1) {
            throw new SeedingException(sprintf('Invalid template slug "%s".', $slug), 1792000401);
        }
        $path = $this->directory() . $slug . '.json';
        if (!is_file($path)) {
            throw new SeedingException(sprintf('No site definition %s%s.json.', self::DIRECTORY, $slug), 1792000402);
        }

        return $this->fromJson((string)file_get_contents($path), self::DIRECTORY . $slug . '.json', $scratch);
    }

    public function fromJson(string $json, string $source, bool $scratch = false): SiteDefinition
    {
        try {
            $document = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new ValidationException($source, ['not valid JSON: ' . $exception->getMessage()]);
        }
        $errors = $this->validator->validate($document, $this->schema());
        if ($errors !== []) {
            throw new ValidationException($source, $errors);
        }
        if (!is_array($data)) {
            throw new ValidationException($source, ['the document is not an object']);
        }
        if (($data['slug'] ?? null) !== pathinfo($source, PATHINFO_FILENAME)) {
            throw new ValidationException($source, [sprintf('/slug: "%s" must match the file name', is_scalar($data['slug'] ?? null) ? (string)$data['slug'] : '')]);
        }

        return $this->factory->create($data, $source, $scratch, self::fileExists(...));
    }

    /**
     * Slugs of the template site definitions that exist, in the order of the
     * reserved blocks. Scratch files (leading underscore) are not listed.
     *
     * @return list<string>
     */
    public function availableSlugs(): array
    {
        return array_values(array_filter(
            ReservedBlocks::slugs(),
            fn (string $slug): bool => is_file($this->directory() . $slug . '.json')
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        $path = $this->directory() . self::SCHEMA;
        $schema = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
        if (!is_array($schema)) {
            throw new SeedingException(sprintf('Unreadable schema %s%s.', self::DIRECTORY, self::SCHEMA), 1792000403);
        }
        /** @var array<string, mixed> $schema */
        return $schema;
    }

    public static function fileExists(string $src): bool
    {
        if (!str_starts_with($src, 'EXT:')) {
            return false;
        }
        $absolute = GeneralUtility::getFileAbsFileName($src);

        return $absolute !== '' && is_file($absolute);
    }

    private function directory(): string
    {
        $directory = GeneralUtility::getFileAbsFileName(self::DIRECTORY);
        if ($directory === '') {
            throw new SeedingException('Cannot resolve ' . self::DIRECTORY, 1792000404);
        }

        return rtrim($directory, '/') . '/';
    }
}
