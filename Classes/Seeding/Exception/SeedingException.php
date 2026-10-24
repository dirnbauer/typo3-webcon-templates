<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Exception;

/**
 * Anything that stops a seed run before or while it writes.
 */
final class SeedingException extends \RuntimeException {}
