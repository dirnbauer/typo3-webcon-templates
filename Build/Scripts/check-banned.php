<?php

declare(strict_types=1);

/*
 * Fails on denylisted strings and files in what the extension ships.
 *
 *   php Build/Scripts/check-banned.php                 scan the roots from Build/Data/banned.json
 *   php Build/Scripts/check-banned.php --path=Resources/Private/Themes/Ombra   scan one path
 *   php Build/Scripts/check-banned.php --self-test      every rule must match its own example
 *
 * Exit codes: 0 clean, 1 violations found, 2 broken configuration.
 * Plain PHP 8.3+, no TYPO3 bootstrap (ddev: ddev exec php packages/webcon_templates/Build/Scripts/check-banned.php).
 */

namespace Webconsulting\WebconTemplates\Build;

final class BannedContentChecker
{
    /** @var list<array{id: string, regex: string, reason: string, example: string, allowed: list<string>}> */
    private array $strings = [];

    /** @var list<array{id: string, regex: string, reason: string}> */
    private array $names = [];

    /** @var array<string, array{id: string, reason: string}> sha256 => rule */
    private array $hashes = [];

    /** @var list<string> */
    private array $roots = [];

    /** @var list<string> */
    private array $skipPaths = [];

    /** @var list<string> */
    private array $textExtensions = [];

    public function __construct(private readonly string $extensionRoot, string $configFile)
    {
        $raw = file_get_contents($configFile);
        if ($raw === false) {
            throw new \RuntimeException('Cannot read ' . $configFile, 1761300001);
        }
        $config = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($config)) {
            throw new \RuntimeException($configFile . ' is not a JSON object', 1761300002);
        }
        $this->roots = $this->stringList($config['roots'] ?? ['Resources']);
        $this->skipPaths = $this->stringList($config['skipPaths'] ?? []);
        $this->textExtensions = array_map('strtolower', $this->stringList($config['textExtensions'] ?? []));
        foreach ((array)($config['strings'] ?? []) as $rule) {
            if (!is_array($rule) || !is_string($rule['id'] ?? null) || !is_string($rule['pattern'] ?? null)) {
                throw new \RuntimeException('Every strings[] rule needs id and pattern', 1761300003);
            }
            $flags = is_string($rule['flags'] ?? null) ? $rule['flags'] : '';
            $regex = $this->compile($rule['pattern'], $flags, $rule['id']);
            $this->strings[] = [
                'id' => $rule['id'],
                'regex' => $regex,
                'reason' => is_string($rule['reason'] ?? null) ? $rule['reason'] : '',
                'example' => is_string($rule['example'] ?? null) ? $rule['example'] : '',
                'allowed' => $this->stringList($rule['allowed'] ?? []),
            ];
        }
        foreach ((array)($config['files'] ?? []) as $rule) {
            if (!is_array($rule) || !is_string($rule['id'] ?? null)) {
                throw new \RuntimeException('Every files[] rule needs an id', 1761300004);
            }
            $reason = is_string($rule['reason'] ?? null) ? $rule['reason'] : '';
            if (is_string($rule['name'] ?? null)) {
                $this->names[] = ['id' => $rule['id'], 'regex' => $this->compile($rule['name'], 'i', $rule['id']), 'reason' => $reason];
            }
            if (is_string($rule['sha256'] ?? null)) {
                if (preg_match('/^[0-9a-f]{64}$/', $rule['sha256']) !== 1) {
                    throw new \RuntimeException('files[' . $rule['id'] . '].sha256 is not a lowercase sha256', 1761300005);
                }
                $this->hashes[$rule['sha256']] = ['id' => $rule['id'], 'reason' => $reason];
            }
        }
    }

    /**
     * Every string rule must match its example and none of its allowed strings,
     * otherwise the pattern is wrong.
     *
     * @return list<string> problems
     */
    public function selfTest(): array
    {
        $problems = [];
        foreach ($this->strings as $rule) {
            if ($rule['example'] === '') {
                $problems[] = $rule['id'] . ': no example';
            } elseif (preg_match($rule['regex'], $rule['example']) !== 1) {
                $problems[] = $rule['id'] . ': does not match its example "' . $rule['example'] . '"';
            }
            foreach ($rule['allowed'] as $allowed) {
                if (preg_match($rule['regex'], $allowed) === 1) {
                    $problems[] = $rule['id'] . ': matches the allowed string "' . $allowed . '"';
                }
            }
        }
        return $problems;
    }

    /**
     * @param list<string> $paths relative to the extension root; empty = configured roots
     * @return list<array{file: string, line: int, id: string, reason: string, match: string}>
     */
    public function scan(array $paths = []): array
    {
        $violations = [];
        foreach ($this->files($paths === [] ? $this->roots : $paths) as $relative => $absolute) {
            array_push($violations, ...$this->checkFile($relative, $absolute));
        }
        return $violations;
    }

    /**
     * @return list<array{file: string, line: int, id: string, reason: string, match: string}>
     */
    private function checkFile(string $relative, string $absolute): array
    {
        $found = [];
        $basename = basename($relative);
        foreach ($this->names as $rule) {
            if (preg_match($rule['regex'], $basename) === 1) {
                $found[] = ['file' => $relative, 'line' => 0, 'id' => $rule['id'], 'reason' => $rule['reason'], 'match' => $basename];
            }
        }
        $hash = hash_file('sha256', $absolute);
        if ($hash !== false && isset($this->hashes[$hash])) {
            $rule = $this->hashes[$hash];
            $found[] = ['file' => $relative, 'line' => 0, 'id' => $rule['id'], 'reason' => $rule['reason'], 'match' => 'sha256 ' . $hash];
        }
        if (preg_match('/-([0-9a-f]{8})\.[a-z0-9]+$/', $basename, $sha8) === 1) {
            foreach ($this->hashes as $banned => $rule) {
                if (str_starts_with($banned, $sha8[1])) {
                    $found[] = ['file' => $relative, 'line' => 0, 'id' => $rule['id'], 'reason' => $rule['reason'] . ' (sha8 in file name)', 'match' => $sha8[1]];
                }
            }
        }
        $extension = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
        if (!in_array($extension, $this->textExtensions, true)) {
            return $found;
        }
        $handle = fopen($absolute, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Cannot read ' . $absolute, 1761300006);
        }
        $number = 0;
        while (($line = fgets($handle)) !== false) {
            $number++;
            foreach ($this->strings as $rule) {
                if (preg_match($rule['regex'], $line, $match) === 1) {
                    $found[] = ['file' => $relative, 'line' => $number, 'id' => $rule['id'], 'reason' => $rule['reason'], 'match' => $match[0]];
                }
            }
        }
        fclose($handle);
        return $found;
    }

    /**
     * @param list<string> $paths
     * @return \Generator<string, string> relative path => absolute path, sorted per root
     */
    private function files(array $paths): \Generator
    {
        foreach ($paths as $path) {
            $absolute = $this->extensionRoot . '/' . trim($path, '/');
            if (is_file($absolute)) {
                yield trim($path, '/') => $absolute;
                continue;
            }
            if (!is_dir($absolute)) {
                continue;
            }
            $list = [];
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($absolute, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                    continue;
                }
                $relative = substr($file->getPathname(), strlen($this->extensionRoot) + 1);
                foreach ($this->skipPaths as $skip) {
                    if (str_contains($relative, $skip)) {
                        continue 2;
                    }
                }
                $list[$relative] = $file->getPathname();
            }
            ksort($list);
            yield from $list;
        }
    }

    private function compile(string $pattern, string $flags, string $id): string
    {
        $regex = '~' . str_replace('~', '\~', $pattern) . '~u' . (str_contains($flags, 'i') ? 'i' : '');
        if (@preg_match($regex, '') === false) {
            throw new \RuntimeException('Rule ' . $id . ' has an invalid pattern: ' . $pattern, 1761300007);
        }
        return $regex;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        return array_values(array_filter(is_array($value) ? $value : [], 'is_string'));
    }
}

$extensionRoot = dirname(__DIR__, 2);
$paths = [];
$selfTest = false;
$arguments = is_array($_SERVER['argv'] ?? null) ? array_values(array_filter($_SERVER['argv'], 'is_string')) : [];
foreach (array_slice($arguments, 1) as $argument) {
    if ($argument === '--self-test') {
        $selfTest = true;
    } elseif (str_starts_with($argument, '--path=')) {
        $paths[] = substr($argument, 7);
    } else {
        fwrite(STDERR, "Usage: php Build/Scripts/check-banned.php [--path=<relative path>]... [--self-test]\n");
        exit(2);
    }
}

try {
    $checker = new BannedContentChecker($extensionRoot, $extensionRoot . '/Build/Data/banned.json');
} catch (\Throwable $error) {
    fwrite(STDERR, 'check-banned: ' . $error->getMessage() . PHP_EOL);
    exit(2);
}

if ($selfTest) {
    $problems = $checker->selfTest();
    foreach ($problems as $problem) {
        fwrite(STDERR, 'self-test: ' . $problem . PHP_EOL);
    }
    echo $problems === [] ? "check-banned: self-test passed\n" : '';
    exit($problems === [] ? 0 : 2);
}

$violations = $checker->scan($paths);
foreach ($violations as $violation) {
    printf(
        "%s%s: [%s] %s (matched \"%s\")\n",
        $violation['file'],
        $violation['line'] > 0 ? ':' . $violation['line'] : '',
        $violation['id'],
        $violation['reason'],
        mb_strimwidth($violation['match'], 0, 80, '…')
    );
}
if ($violations === []) {
    echo "check-banned: no denylisted strings or files\n";
    exit(0);
}
fwrite(STDERR, sprintf("check-banned: %d violation(s)\n", count($violations)));
exit(1);
