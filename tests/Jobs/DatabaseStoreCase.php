<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Jobs;

use EugeneErg\Framework\Jobs\DatabaseStore;
use EugeneErg\Framework\Jobs\JobTables;
use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Jobs\Contracts\Store;
use EugeneErg\Jobs\NewJob;
use EugeneErg\Jobs\Testing\StorePromises;
use EugeneErg\Preparer\Enum\IsolationLevel;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
abstract class DatabaseStoreCase extends TestCase
{
    use StorePromises;

    protected Database $database;

    #[Override]
    protected function setUp(): void
    {
        $this->database = new Database($this->driver());
        $this->database->clear();

        foreach ((new JobTables())->create() as $statement) {
            $this->database->connection->execute($statement);
        }
    }

    abstract protected function driver(): Driver;

    final public function testNobodyTakesAJobThatIsBeingReplaced(): void
    {
        $this->add('old', 0, 'key');
        $other = new Database($this->driver());
        $other->connection->begin();
        (new DatabaseStore($other->connection, new JobTables()))->add(new NewJob(self::id('new'), 'mail', '{}', 'key', self::at(0)));
        self::assertNull($this->take(0), 'the data of the new one are not seen yet');
        $other->connection->commit();
        self::assertSame(self::id('new'), $this->take(0)?->id);
    }

    final public function testNobodyWaitsForAnotherWorker(): void
    {
        $this->add('a', 0);
        $this->add('b', 1);
        $other = new Database($this->driver());
        $other->connection->begin(IsolationLevel::ReadCommitted);
        self::assertSame(self::id('a'), (new DatabaseStore($other->connection, new JobTables()))->take(['mail' => 60], self::at(1))?->id);
        self::assertSame(self::id('b'), $this->take(1)?->id);
        self::assertNull($this->take(1));
        $other->connection->rollBack();
        self::assertSame(self::id('a'), $this->take(1)?->id);
    }

    final public function testKeysAreToldApartToTheLetter(): void
    {
        foreach (['anna', 'Anna', "\u{E4}nna", 'anna '] as $number => $key) {
            $this->add("{$number}", $number, $key);
        }

        self::assertSame(['0', '1', '2', '3'], $this->taken());
    }

    final public function testTheAttemptsAreCountedAnew(): void
    {
        $this->add('a', 0, 'key');
        self::assertSame([0], $this->attempts());
        $job = $this->take(0);
        self::assertNotNull($job);
        self::assertSame(32, \strlen($job->token));
        self::assertTrue($this->store()->again($job, self::at(0), 'It has failed.'));
        self::assertSame([1], $this->attempts());
        $this->add('b', 0, 'key');
        self::assertSame([0], $this->attempts());
        $job = $this->take(0);
        self::assertNotNull($job);
        self::assertTrue($this->store()->fail($job, self::at(0), 'It has failed.'));
        self::assertFalse($this->store()->done($job), 'it is not of the worker any more');
        self::assertTrue($this->store()->retry($job->id, self::at(0)));
        self::assertSame([0], $this->attempts());
        $this->database->pdo->exec('DELETE FROM jobs');
        $this->plan('c', 0, 'key');
        self::assertSame([0], $this->attempts());
    }

    final public function testTheColumnsAreAsLongAsTheyMustBe(): void
    {
        $schema = $this->database->isMySql() ? 'database()' : 'current_schema()';

        self::assertSame(['id 32', 'name 100', 'place 64', 'token 32'], $this->database->values("SELECT concat(column_name, ' ', character_maximum_length) FROM information_schema.columns WHERE table_schema = {$schema} AND table_name = 'jobs' AND data_type LIKE '%char%' ORDER BY column_name"));
    }

    final public function testWorkIsTogetherWithItsEnd(): void
    {
        $this->add('a', 0);
        $job = $this->take(0);
        self::assertNotNull($job);
        $this->database->connection->begin();
        self::assertTrue($this->store()->done($job));
        $this->database->connection->rollBack();
        self::assertTrue($this->store()->done($job));
    }

    final public function testManyWorkersDoEveryJobOnce(): void
    {
        $this->database->pdo->exec('CREATE TABLE did (what VARCHAR(40))');
        $processes = [];

        foreach (['giver', 'giver', 'worker', 'worker', 'worker', 'worker'] as $number => $role) {
            $process = proc_open([PHP_BINARY, __DIR__ . '/crowd.php', $role, "{$number}"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, env_vars: ['DRIVER' => $this->driver()->value, ...getenv()]);
            self::assertIsResource($process);
            $processes[] = [$process, $pipes[1] ?? null, $pipes[2] ?? null];
        }

        foreach ($processes as [$process, $output, $errors]) {
            self::assertNotNull($output);
            self::assertNotNull($errors);
            self::assertSame('', stream_get_contents($output) . stream_get_contents($errors));
            self::assertSame(0, proc_close($process));
        }

        $did = array_count_values(array_map(strval(...), array_filter($this->database->values('SELECT what FROM did'), is_string(...))));
        unset($did['the same']);
        self::assertCount(100, $did);
        self::assertSame([1], array_values(array_unique($did)));
        self::assertSame([], $this->database->values('SELECT id FROM jobs'));
    }

    /** @return list<int> as they lie in the table */
    private function attempts(): array
    {
        return array_map(static fn(mixed $attempts): int => is_numeric($attempts) ? (int) $attempts : -1, $this->database->values('SELECT attempts FROM jobs'));
    }

    #[Override]
    private function store(): Store
    {
        return new DatabaseStore($this->database->connection, new JobTables());
    }
}
