<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
use DateTimeImmutable;
use EugeneErg\Framework\Database\Row;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Row::class)]
final class RowTest extends TestCase
{
    public function testGivesWhatIsKept(): void
    {
        $row = new Row(['text' => 'a', 'integer' => 5, 'nothing' => null]);

        self::assertSame(['a', 'a', null, 5], [$row->text('text'), $row->textOrNull('text'), $row->textOrNull('nothing'), $row->integer('integer')]);
    }

    /** @param Closure(Row): mixed $read */
    #[DataProvider('provideAnotherTypeIsNoticedCases')]
    public function testAnotherTypeIsNoticed(string $message, Closure $read): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        $read(new Row(['text' => 'a', 'integer' => 5, 'nothing' => null]));
    }

    /** @return iterable<array{string, Closure(Row): mixed}> */
    public static function provideAnotherTypeIsNoticedCases(): iterable
    {
        yield ['The column integer must hold a text.', static fn(Row $row): string => $row->text('integer')];

        yield ['The column nothing must hold a text.', static fn(Row $row): string => $row->text('nothing')];

        yield ['The column integer must hold a text.', static fn(Row $row): ?string => $row->textOrNull('integer')];

        yield ['The column text must hold an integer.', static fn(Row $row): int => $row->integer('text')];

        yield ['The column nothing must hold a moment.', static fn(Row $row): DateTimeImmutable => $row->moment('nothing')];

        yield ['The column text must hold a moment.', static fn(Row $row): DateTimeImmutable => $row->moment('text')];
    }
}
