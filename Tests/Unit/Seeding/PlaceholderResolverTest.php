<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Seeding;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\PlaceholderResolver;

final class PlaceholderResolverTest extends TestCase
{
    /**
     * @return \Closure(string, string): ?int
     */
    private static function lookup(): \Closure
    {
        return static fn (string $type, string $target): ?int => match ($type . ':' . $target) {
            'page:home' => 7000,
            'page:book' => 7012,
            'pageuid:book' => 7012,
            'site:camino' => 1,
            'record:home/hero' => 4711,
            default => null,
        };
    }

    #[Test]
    public function textWithoutPlaceholdersIsReturnedUntouched(): void
    {
        self::assertSame('Smiles, planned *by hand* | {braces} and {{ page:home }}', PlaceholderResolver::resolve('Smiles, planned *by hand* | {braces} and {{ page:home }}', self::lookup()));
        self::assertSame([], PlaceholderResolver::references('mail@example.com, {{not a placeholder}}'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function resolvableValues(): iterable
    {
        yield 'page link' => ['{{page:book}}', 't3://page?uid=7012'];
        yield 'page link with fragment' => ['{{page:home}}#contact', 't3://page?uid=7000#contact'];
        yield 'fixed uid' => ['{{uid:102}}', 't3://page?uid=102'];
        yield 'site root' => ['{{site:camino}}', 't3://page?uid=1'];
        yield 'record uid is bare' => ['{{record:home/hero}}', '4711'];
        yield 'page uid is bare (page relations)' => ['{{pageuid:book}},{{pageuid:book}}', '7012,7012'];
        yield 'several in RTE' => [
            '<p><a href="{{page:home}}">Home</a> and <a href="{{page:book}}">book</a>, <a href="{{uid:101}}">privacy</a></p>',
            '<p><a href="t3://page?uid=7000">Home</a> and <a href="t3://page?uid=7012">book</a>, <a href="t3://page?uid=101">privacy</a></p>',
        ];
        yield 'same placeholder twice' => ['{{page:home}} {{page:home}}', 't3://page?uid=7000 t3://page?uid=7000'];
    }

    #[Test]
    #[DataProvider('resolvableValues')]
    public function placeholdersAreReplaced(string $value, string $expected): void
    {
        self::assertSame($expected, PlaceholderResolver::resolve($value, self::lookup()));
    }

    #[Test]
    public function unknownTargetMakesTheValueWaitForALaterPass(): void
    {
        self::assertNull(PlaceholderResolver::resolve('<a href="{{page:home}}">a</a> <a href="{{page:later}}">b</a>', self::lookup()));
    }

    #[Test]
    public function referencesAreListedInOrder(): void
    {
        self::assertSame(
            [
                ['type' => 'page', 'target' => 'book', 'token' => '{{page:book}}'],
                ['type' => 'uid', 'target' => '102', 'token' => '{{uid:102}}'],
                ['type' => 'record', 'target' => 'home/hero', 'token' => '{{record:home/hero}}'],
            ],
            PlaceholderResolver::references('x {{page:book}} y {{uid:102}} {{record:home/hero}}')
        );
    }

    #[Test]
    public function referencesInNestedValues(): void
    {
        $references = PlaceholderResolver::referencesIn(['a' => '{{page:home}}', 'b' => ['c' => 7, 'd' => '{{site:camino}}'], 'e' => true]);
        self::assertSame(['home', 'camino'], array_column($references, 'target'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPlaceholders(): iterable
    {
        yield 'uid not numeric' => ['{{uid:abc}}'];
        yield 'uid zero' => ['{{uid:0}}'];
        yield 'page key with capitals' => ['{{page:Home}}'];
        yield 'record without page' => ['{{record:hero}}'];
        yield 'empty target' => ['{{page:}}'];
    }

    #[Test]
    #[DataProvider('invalidPlaceholders')]
    public function invalidPlaceholdersThrow(string $value): void
    {
        $this->expectException(SeedingException::class);
        PlaceholderResolver::references($value);
    }

    #[Test]
    public function aLookupReturningANonPositiveUidThrows(): void
    {
        $this->expectException(SeedingException::class);
        PlaceholderResolver::resolve('{{page:home}}', static fn (): int => 0);
    }
}
