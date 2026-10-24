<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Seeding;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Seeding\Definition\IdentityEntry;
use Webconsulting\WebconTemplates\Seeding\IdentityHasher;

final class IdentityHasherTest extends TestCase
{
    #[Test]
    public function hashIsASha1(): void
    {
        self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', IdentityHasher::hash(['header' => 'Odera']));
    }

    #[Test]
    public function keyOrderDoesNotMatter(): void
    {
        self::assertSame(
            IdentityHasher::hash(['values' => ['header' => 'A', 'colPos' => 0], 'files' => ['image' => []]]),
            IdentityHasher::hash(['files' => ['image' => []], 'values' => ['colPos' => 0, 'header' => 'A']])
        );
    }

    #[Test]
    public function databaseTypesDoNotMatter(): void
    {
        // The database returns "0" or 0, the fixture says false or 0.
        self::assertSame(IdentityHasher::hash(['hidden' => 0, 'layout' => 10, 'ratio' => 2.0]), IdentityHasher::hash(['hidden' => '0', 'layout' => '10', 'ratio' => '2']));
        self::assertSame(IdentityHasher::hash(['featured' => true, 'hidden' => false]), IdentityHasher::hash(['featured' => 1, 'hidden' => 0]));
    }

    #[Test]
    public function listOrderMatters(): void
    {
        self::assertNotSame(IdentityHasher::hash(['children' => ['a', 'b']]), IdentityHasher::hash(['children' => ['b', 'a']]));
    }

    #[Test]
    public function nullIsNotAnEmptyString(): void
    {
        // An inherited alternative text (NULL) is not an empty, decorative one.
        self::assertNotSame(IdentityHasher::hash(['alternative' => null]), IdentityHasher::hash(['alternative' => '']));
    }

    #[Test]
    public function anyChangedValueChangesTheHash(): void
    {
        $base = ['values' => ['header' => 'Smiles, planned *by hand*', 'bodytext' => '<p>Text</p>'], 'files' => ['image' => [['sha1', 'alt', null]]]];
        $edited = $base;
        $edited['values']['header'] = 'Smiles, planned by hand';
        $otherFile = $base;
        $otherFile['files']['image'][0][1] = 'other alt';
        self::assertNotSame(IdentityHasher::hash($base), IdentityHasher::hash($edited));
        self::assertNotSame(IdentityHasher::hash($base), IdentityHasher::hash($otherFile));
        self::assertSame(IdentityHasher::hash($base), IdentityHasher::hash($base));
    }

    #[Test]
    public function canonicalFormSortsNestedMaps(): void
    {
        self::assertSame(['a' => ['x' => '1', 'y' => '2'], 'b' => ['3', '4']], IdentityHasher::canonicalize(['b' => [3, 4], 'a' => ['y' => 2, 'x' => 1]]));
    }

    #[Test]
    public function objectsCannotBeHashed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IdentityHasher::hash(['value' => new \stdClass()]);
    }

    #[Test]
    public function identityEntryRoundTripsThroughTheRegistryFormat(): void
    {
        $entry = new IdentityEntry('tt_content', 4711, str_repeat('a', 40), str_repeat('b', 40), ['bodytext', 'header', 'pid'], ['image'], 'page:home|rec:home/hero', 'page:home');
        $copy = IdentityEntry::fromArray($entry->toArray());
        self::assertEquals($entry, $copy);
        self::assertTrue($entry->isComplete());
        self::assertFalse((new IdentityEntry('pages', 7000, '', '', [], [], '', null))->isComplete());
        self::assertNull(IdentityEntry::fromArray(['t' => 'pages', 'u' => 0]));
        self::assertNull(IdentityEntry::fromArray(['u' => 5]));
    }
}
