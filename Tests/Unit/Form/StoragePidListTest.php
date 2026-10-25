<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Form\Model\InvalidStoragePidException;
use Webconsulting\WebconTemplates\Form\Model\StoragePidList;

final class StoragePidListTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<int>}>
     */
    public static function validLists(): iterable
    {
        yield 'one' => ['7920', [7920]];
        yield 'commas' => ['7920,7921,7922', [7920, 7921, 7922]];
        yield 'spaces after commas' => ['7920, 7921 , 7922', [7920, 7921, 7922]];
        yield 'line breaks and semicolons' => ["7920\n7921;7922", [7920, 7921, 7922]];
        yield 'duplicates once, first order kept' => ['7925,7920,7925', [7925, 7920]];
        yield 'trailing comma' => ['7920,', [7920]];
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('validLists')]
    public function parsesWholeNumbers(string $value, array $expected): void
    {
        self::assertSame($expected, StoragePidList::fromString($value)->pids);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidLists(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'only separators' => [' , ; ', ''];
        yield 'letters' => ['7920,79a', '79a'];
        yield 'negative' => ['7920,-1', '-1'];
        yield 'zero' => ['0', '0'];
        yield 'leading zero' => ['07920', '07920'];
        yield 'decimal' => ['7920.5', '7920.5'];
        yield 'range syntax' => ['7920-7929', '7920-7929'];
        yield 'too big' => ['99999999999', '99999999999'];
    }

    #[Test]
    #[DataProvider('invalidLists')]
    public function rejectsAnythingButPageUidsAndNamesTheToken(string $value, string $token): void
    {
        try {
            StoragePidList::fromString($value);
            self::fail('Expected an InvalidStoragePidException.');
        } catch (InvalidStoragePidException $exception) {
            self::assertSame($token, $exception->token);
        }
    }

    #[Test]
    public function describesConsecutiveFoldersAsARange(): void
    {
        self::assertSame('7920–7929', StoragePidList::fromString('7929,7920,7921,7922,7923,7924,7925,7926,7927,7928')->describe());
        self::assertSame('7920, 7924', StoragePidList::fromString('7924,7920')->describe());
        self::assertSame('7920, 7921, 7925–7927', StoragePidList::fromString('7920,7921,7925,7926,7927')->describe());
        self::assertSame('7920', StoragePidList::fromString('7920')->describe());
    }

    #[Test]
    public function storesTheListWithoutSpaces(): void
    {
        self::assertSame('7920,7921', StoragePidList::fromString(' 7920 , 7921 ')->toString());
    }
}
