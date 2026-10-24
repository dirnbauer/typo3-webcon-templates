<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Mapping;

/**
 * One section of an upstream page → one content element of an archetype
 * (contract §5) in a variant (core `layout`), with field/file/collection rules.
 */
final readonly class SectionRule
{
    /**
     * @param list<FieldRule> $fields
     * @param list<FileRule> $files
     * @param list<CollectionRule> $collections
     * @param list<string> $drop selectors removed before extraction and drafting
     * @param array<string, array<string, string|int|float|bool>> $flexform
     */
    public function __construct(
        public string $key,
        public string $route,
        public string $select,
        public string $archetype,
        public string $ctype,
        public ?string $variant,
        public ?int $layout,
        public int $colPos,
        public ?string $frameClass,
        public ?int $headerLayout,
        public ?int $imageorient,
        public array $fields,
        public array $files,
        public array $collections,
        public array $drop,
        public array $flexform,
        public bool $optional,
        public bool $hidden,
    ) {}
}
