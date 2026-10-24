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
                if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0775, true) && !is_dir(dirname($file))) {
                    throw new \RuntimeException(sprintf('Cannot create %s', dirname($file)), 1792100901);
                }
                if (file_put_contents($file, $entry['content']) === false) {
                    throw new \RuntimeException(sprintf('Cannot write %s', $file), 1792100902);
                }
                $written++;
            }
            if ($entry['policy'] !== self::CREATE && in_array($entry['action'], ['create', 'update', 'unchanged'], true)) {
                $this->lock[$path] = hash('sha256', $entry['content']);
            }
        }
        ksort($this->lock);
        $json = json_encode(['note' => 'sha256 of every file webcon-templates:import last wrote; a file whose current sha differs was edited by hand and is not overwritten without --force.', 'outputs' => $this->lock], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (!is_file($this->lockFile) || (string)file_get_contents($this->lockFile) !== $json) {
            file_put_contents($this->lockFile, $json);
        }

        return $written;
    }
}
