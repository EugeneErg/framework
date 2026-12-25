<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Uploads;

use DateTimeImmutable;
use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Framework\Tests\Sync\Server;
use EugeneErg\Framework\Uploads\DatabaseRecords;
use EugeneErg\Framework\Uploads\UploadTable;
use EugeneErg\Uploads\Contracts\Records;
use EugeneErg\Uploads\Testing\RecordsPromises;
use EugeneErg\Uploads\Upload;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @internal
 */
abstract class DatabaseRecordsCase extends TestCase
{
    use RecordsPromises;

    protected Database $database;

    #[Override]
    protected function setUp(): void
    {
        $this->database = new Database($this->driver());
        $this->database->clear();

        foreach ((new UploadTable())->create() as $statement) {
            $this->database->connection->execute($statement);
        }
    }

    abstract protected function driver(): Driver;

    final public function testAFileIsKeptOnlyWithTheTransaction(): void
    {
        $upload = $this->upload('a');
        $this->records()->add($upload);
        $this->database->connection->begin();
        $this->records()->change($upload->id, static fn(Upload $now): Upload => $now->kept());
        self::assertTrue($this->records()->byId($upload->id)?->isKept());
        $this->database->connection->rollBack();

        self::assertEquals($upload, $this->records()->byId($upload->id));
    }

    final public function testOwnersAndNamesAreToldApartToTheLetter(): void
    {
        foreach (['anna', 'Anna', 'anna '] as $number => $owner) {
            self::assertTrue($this->records()->add(new Upload(self::id("{$number}"), $owner, 'cat', 1, 0, '', self::at(0))));
        }

        self::assertTrue($this->records()->add(new Upload(self::id('3'), 'anna', 'Cat', 1, 0, '', self::at(0))));
        self::assertSame(self::id('1'), $this->records()->byName('Anna', 'cat')?->id);
        self::assertSame([2, 1, 1], [$this->records()->waiting('anna')->files, $this->records()->waiting('Anna')->files, $this->records()->waiting('anna ')->files]);
    }

    final public function testALongFileIsWrittenOf(): void
    {
        $upload = new Upload(self::id('a'), str_repeat("\u{44F}", 255), str_repeat('n', 100), 1 << 40, 1 << 39, str_repeat('m', 4096), self::at(0));
        $this->records()->add($upload);

        self::assertEquals($upload, $this->records()->byId($upload->id));
        $schema = $this->database->isMySql() ? 'database()' : 'current_schema()';
        self::assertSame(['id 32', 'name 100', 'owner 255', 'place 64'], $this->database->values("SELECT concat(column_name, ' ', character_maximum_length) FROM information_schema.columns WHERE table_schema = {$schema} AND table_name = 'uploads' AND data_type LIKE '%char%' ORDER BY column_name"));
    }

    /** @throws RuntimeException */
    final public function testOneOfManyAddsAPiece(): void
    {
        $this->records()->add(new Upload(self::id('a'), 'anna', 'cat', 8, 0, '', new DateTimeImmutable('+1 day')));

        self::assertCount(1, array_keys($this->together('grow'), true, true));
        self::assertSame(1, $this->records()->byId(self::id('a'))?->offset);
    }

    /** @throws RuntimeException */
    final public function testOneOfManyBeginsAFile(): void
    {
        self::assertCount(1, array_keys($this->together('add'), true, true));
        self::assertSame(1, $this->records()->waiting('anna')->files);
    }

    /** @throws RuntimeException */
    final public function testAChangeWaitsForTheEndOfAnotherAndAReadingDoesNot(): void
    {
        $this->records()->add($this->upload('a'));
        $server = new Server($this->driver(), __DIR__ . '/worker.php');
        $server->ask('keepSlowly', []);

        self::assertSame([true], $server->answer(), 'it has written, and the transaction goes on');

        self::assertFalse($this->records()->byId(self::id('a'))?->isKept(), 'the other has not ended yet');
        $isKept = null;
        $this->records()->change(self::id('a'), static function (Upload $now) use (&$isKept): Upload {
            $isKept = $now->isKept();

            return $now;
        });
        self::assertTrue($isKept, 'it has seen what was written, and not what was before');
    }

    #[Override]
    private function records(): Records
    {
        return new DatabaseRecords($this->database->connection, new UploadTable());
    }

    /**
     * @return list<mixed>
     *
     * @throws RuntimeException
     */
    private function together(string $what): array
    {
        $servers = [];

        for ($number = 0; $number < 8; ++$number) {
            $servers[] = new Server($this->driver(), __DIR__ . '/worker.php');
        }

        foreach ($servers as $server) {
            $server->ask($what, []);
        }

        return array_map(static fn(Server $server): mixed => $server->answer()[0] ?? null, $servers);
    }
}
