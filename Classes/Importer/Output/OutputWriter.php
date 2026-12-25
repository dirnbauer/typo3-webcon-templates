<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Output;

/**
 * Collects every file the filters want to write, decides per file, and writes
 * only on commit (never in --dry-run). Policies:
 * - `data`   generated data (site JSON, fixtures, generated CSS): written when new,
 *            identical, or untouched since the last import (sha in import.lock.json);
 *            a hand-edited file is skipped and reported unless --force
 * - `build`  derived build products (theme.css): always rewritten
 * - `create` first drafts (--write-templates): only when the file does not exist
 */
final class OutputWriter
{
    public const string DATA = 'data';
    public const string BUILD = 'build';
    public const string CREATE = 'create';

    /** @var array<string, array{content: string, policy: string, action: string, filter: string, pending?: int}> */
    private array $plan = [];

    /** @var array<string, string> */
    private array $lock;

    public function __construct(
        private readonly string $root,
        private readonly string $lockFile,
        private readonly bool $force = false,
    ) {
        $this->lock = [];
        if (is_file($lockFile)) {
            $data = json_decode((string)file_get_contents($lockFile), true);
            if (is_array($data) && is_array($data['outputs'] ?? null)) {
                foreach ($data['outputs'] as $path => $sha) {
                    if (is_string($path) && is_string($sha)) {
                        $this->lock[$path] = $sha;
                    }
                }
            }
        }
    }

    public function write(string $relative, string $content, string $policy, string $filter): string
    {
        $relative = ltrim($relative, '/');
        $file = $this->root . '/' . $relative;
        $exists = is_file($file);
        $current = $exists ? (string)file_get_contents($file) : null;
        $action = match (true) {
            !$exists => 'create',
            $current === $content => 'unchanged',
            $policy === self::CREATE => 'skip-exists',
            $policy === self::BUILD => 'update',
            $this->force => 'update',
            isset($this->lock[$relative]) && $this->lock[$relative] === hash('sha256', (string)$current) => 'update',
            !isset($this->lock[$relative]) => 'skip-unknown',
            default => 'skip-edited',
        };
        $this->plan[$relative] = ['content' => $content, 'policy' => $policy, 'action' => $action, 'filter' => $filter];

        return $action;
    }

    /**
     * Dry-run entry for a file whose bytes are not produced (an image the
     * converter would encode): reported, never committed.
     */
    public function pending(string $relative, int $sourceBytes, string $filter): void
    {
        $relative = ltrim($relative, '/');
        $this->plan[$relative] = ['content' => '', 'policy' => self::DATA, 'action' => is_file($this->root . '/' . $relative) ? 'unchanged' : 'create', 'filter' => $filter, 'pending' => $sourceBytes];
    }

    /** True when the file exists or is planned (used for content-addressed fixtures). */
    public function exists(string $relative): bool
    {
        return isset($this->plan[ltrim($relative, '/')]) || is_file($this->root . '/' . ltrim($relative, '/'));
    }

    /** Planned content (or the current file) for files another filter appends to. */
    public function planned(string $relative): ?string
    {
        $relative = ltrim($relative, '/');
        if (isset($this->plan[$relative]) && !isset($this->plan[$relative]['pending'])) {
            return $this->plan[$relative]['content'];
        }
        $file = $this->root . '/' . $relative;

        return is_file($file) ? (string)file_get_contents($file) : null;
    }

    /**
     * @return array<string, array{action: string, policy: string, filter: string, bytes: int}>
     */
    public function plan(): array
    {
        $out = [];
        foreach ($this->plan as $path => $entry) {
            $out[$path] = ['action' => $entry['action'], 'policy' => $entry['policy'], 'filter' => $entry['filter'], 'bytes' => $entry['pending'] ?? strlen($entry['content'])];
        }
        ksort($out);

        return $out;
    }

    /**
     * Writes the plan. Returns the number of files written.
     */
    public function commit(): int
    {
        $written = 0;
        foreach ($this->plan as $path => $entry) {
            if (isset($entry['pending'])) {
                continue;
            }
            if (in_array($entry['action'], ['create', 'update'], true)) {
                $file = $this->root . '/' . $path;
                $this->writeAtomically($file, $entry['content'], 1792100902);
                $written++;
            }
            if ($entry['policy'] !== self::CREATE && in_array($entry['action'], ['create', 'update', 'unchanged'], true)) {
                $this->lock[$path] = hash('sha256', $entry['content']);
            }
        }
        ksort($this->lock);
        $json = json_encode(['note' => 'sha256 of every file webcon-templates:import last wrote; a file whose current sha differs was edited by hand and is not overwritten without --force.', 'outputs' => $this->lock], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (!is_file($this->lockFile) || (string)file_get_contents($this->lockFile) !== $json) {
            $this->writeAtomically($this->lockFile, $json, 1792100903);
        }

        return $written;
    }

    private function writeAtomically(string $file, string $content, int $errorCode): void
    {
        $directory = dirname($file);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Cannot create %s', $directory), 1792100901);
        }

        $existingMode = null;
        if (is_file($file)) {
            $permissions = @fileperms($file);
            if ($permissions === false) {
                throw new \RuntimeException(sprintf('Cannot read permissions of %s', $file), $errorCode);
            }
            $existingMode = $permissions & 0o777;
        }

        // Create the empty sibling exclusively at 0600 (mkstemp) before writing any bytes so
        // replacing a restrictive file never exposes its contents under broader permissions.
        $temporaryFile = @tempnam($directory, '.' . substr(basename($file), 0, 32) . '.tmp.');
        if ($temporaryFile === false) {
            throw new \RuntimeException(sprintf('Cannot write %s', $file), $errorCode);
        }
        try {
            $realDirectory = realpath($directory);
            $realTempDirectory = realpath(dirname($temporaryFile));
            if ($realDirectory === false || $realTempDirectory !== $realDirectory) {
                throw new \RuntimeException(sprintf('Cannot write %s', $file), $errorCode);
            }
            if (!@chmod($temporaryFile, 0o600)) {
                throw new \RuntimeException(sprintf('Cannot set permissions on %s', $file), $errorCode);
            }

            $handle = @fopen($temporaryFile, 'wb');
            if ($handle === false) {
                throw new \RuntimeException(sprintf('Cannot write %s', $file), $errorCode);
            }
            try {
                $expected = strlen($content);
                $written = 0;
                while ($written < $expected) {
                    $chunk = @fwrite($handle, substr($content, $written));
                    if ($chunk === false || $chunk === 0) {
                        throw new \RuntimeException(sprintf('Cannot write %s', $file), $errorCode);
                    }
                    $written += $chunk;
                }
            } finally {
                fclose($handle);
            }

            $targetMode = $existingMode ?? (0o666 & ~umask());
            if ($targetMode !== 0o600 && !@chmod($temporaryFile, $targetMode)) {
                throw new \RuntimeException(sprintf('Cannot set permissions on %s', $file), $errorCode);
            }
            if (!@rename($temporaryFile, $file)) {
                throw new \RuntimeException(sprintf('Cannot replace %s', $file), $errorCode);
            }
        } finally {
            if (is_file($temporaryFile)) {
                @unlink($temporaryFile);
            }
        }
    }
}
