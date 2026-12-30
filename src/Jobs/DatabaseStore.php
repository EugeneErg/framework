<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use Closure;
use DateTimeImmutable;
use EugeneErg\Framework\Database\Row;
use EugeneErg\Jobs\Contracts\Store;
use EugeneErg\Jobs\FailedJob;
use EugeneErg\Jobs\NewJob;
use EugeneErg\Jobs\TakenJob;
use EugeneErg\Preparer\Enum\IsolationLevel;
use EugeneErg\Preparer\Enum\LockWait;
use EugeneErg\Preparer\Query\DeleteQuery;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\UpdateQuery;
use EugeneErg\Preparer\Source\Rows;
use EugeneErg\Preparer\Type\BooleanType;
use EugeneErg\PreparerPdo\Connection;
use Override;
use Random\Randomizer;

/**
 * The jobs in the database of the project: what is added in a transaction is there only if the transaction is.
 *
 * @internal
 */
final readonly class DatabaseStore implements Store, Waiting
{
    /** A deadlock with others is no reason to fail. */
    private const int ATTEMPTS = 5;

    /** More than there are workers at one moment. */
    private const int CANDIDATES = 100;

    public function __construct(private Connection $connection, private JobTables $tables) {}

    #[Override]
    public function add(NewJob $job): void
    {
        $insert = $this->inserted($job, 0, null);

        if ($job->key !== null) {
            // the row stays locked until the transaction ends, and take() passes it by
            $insert = $insert->onConflictUpdate(['name', 'place'], ['id' => $job->id, 'arguments' => $job->arguments, 'at' => $job->at, 'attempts' => 0, 'error' => null]);
        }

        $this->whole(fn(): int => $this->connection->execute($insert));
    }

    #[Override]
    public function plan(NewJob $job): void
    {
        $this->whole(fn(): int => $this->connection->execute($this->inserted($job, 0, null)->onConflictDoNothing(['name', 'place'])));
    }

    #[Override]
    public function take(array $seconds, DateTimeImmutable $now): ?TakenJob
    {
        $jobs = $this->tables->jobs;
        $isFree = $jobs->name->in(...array_keys($seconds))->and($jobs->failed_at->isNull(), $jobs->getDateTime('at')->lessOrEquals($now));
        // to sort them, MySQL would lock them all, and the other workers would see nothing: so first who comes first, and then a lock of one
        $first = $this->connection->fetchAll((new Rows(limit: self::CANDIDATES))->from($jobs)->where($isFree)->orderBy($jobs->at)->orderBy($jobs->id)->select(['id' => $jobs->id]));

        foreach ($first as $candidate) {
            $job = $this->whole(fn(): ?TakenJob => $this->taken((new Row($candidate))->text('id'), $isFree, $seconds, $now));

            if ($job !== null) {
                return $job;
            }
        }

        return null;
    }

    #[Override]
    public function keep(TakenJob $job, DateTimeImmutable $until): bool
    {
        return $this->changes((new Rows())->from($this->tables->jobs)->where($this->own($job))->update($this->tables->jobs, ['at' => $until]));
    }

    #[Override]
    public function done(TakenJob $job): bool
    {
        return $this->changes((new Rows())->from($this->tables->jobs)->where($this->own($job))->delete($this->tables->jobs));
    }

    #[Override]
    public function again(TakenJob $job, DateTimeImmutable $at, string $error): bool
    {
        return $this->release($this->own($job), $at, $job->attempt, $error);
    }

    #[Override]
    public function fail(TakenJob $job, DateTimeImmutable $now, string $error): bool
    {
        return $this->changes((new Rows())->from($this->tables->jobs)->where($this->own($job))->update($this->tables->jobs, ['token' => null, 'error' => $error, 'failed_at' => $now]));
    }

    #[Override]
    public function failed(int $limit): array
    {
        $jobs = $this->tables->jobs;
        $rows = $this->connection->fetchAll((new Rows(limit: $limit))
            ->from($jobs)
            ->where($jobs->failed_at->isNull()->not())
            ->orderBy($jobs->failed_at, true)
            ->orderBy($jobs->id)
            ->select(['id' => $jobs->id, 'name' => $jobs->name, 'arguments' => $jobs->arguments, 'job_key' => $jobs->job_key, 'attempts' => $jobs->attempts, 'error' => $jobs->error, 'failed_at' => $jobs->failed_at]));

        return array_map(static function (array $values): FailedJob {
            $row = new Row($values);

            return new FailedJob($row->text('id'), $row->text('name'), $row->text('arguments'), $row->textOrNull('job_key'), $row->integer('attempts'), $row->text('error'), $row->moment('failed_at'));
        }, $rows);
    }

    #[Override]
    public function retry(string $id, DateTimeImmutable $now): bool
    {
        return $this->release($this->failedOne($id), $now, 0, null);
    }

    #[Override]
    public function forget(string $id): bool
    {
        return $this->changes((new Rows())->from($this->tables->jobs)->where($this->failedOne($id))->delete($this->tables->jobs));
    }

    #[Override]
    public function waitsSince(array $names): ?DateTimeImmutable
    {
        $jobs = $this->tables->jobs;
        // @infection-ignore-all of more rows only the first one is taken all the same
        $first = $this->connection->fetchOne((new Rows(limit: 1))
            ->from($jobs)
            ->where($jobs->name->in(...$names)->and($jobs->failed_at->isNull()))
            ->orderBy($jobs->at)
            ->select(['at' => $jobs->at]));

        return $first === null ? null : (new Row($first))->moment('at'); // of a taken one it is the end of its time
    }

    /** @param array<string, positive-int> $seconds */
    private function taken(string $id, BooleanType $isFree, array $seconds, DateTimeImmutable $now): ?TakenJob
    {
        $jobs = $this->tables->jobs;
        $found = $this->connection->fetchOne((new Rows())
            ->from($jobs)
            ->where($jobs->id->equals($id)->and($isFree))
            ->lock(wait: LockWait::SkipLocked)
            ->select(['name' => $jobs->name, 'arguments' => $jobs->arguments, 'attempts' => $jobs->attempts]));

        if ($found === null) {
            return null; // another worker was quicker
        }

        $row = new Row($found);
        $job = new TakenJob($id, bin2hex((new Randomizer())->getBytes(16)), $row->text('name'), $row->text('arguments'), $row->integer('attempts') + 1); // @phpstan-ignore argument.type (they are never less than 0)
        $this->connection->execute((new Rows())
            ->from($jobs)
            ->where($jobs->id->equals($id))
            ->update($jobs, ['token' => $job->token, 'place' => $id, 'attempts' => $job->attempt, 'at' => $now->setTimestamp($now->getTimestamp() + $seconds[$job->name])])); // @phpstan-ignore offsetAccess.notFound (it was looked for by these names)

        return $job;
    }

    /** The row is put anew, and only if its place is free: a check before a change would leave a moment between them. */
    private function release(BooleanType $which, DateTimeImmutable $at, int $attempts, ?string $error): bool
    {
        return $this->whole(function () use ($which, $at, $attempts, $error): bool {
            $jobs = $this->tables->jobs;
            $found = $this->connection->fetchOne((new Rows())->from($jobs)->where($which)->lock()->select(['id' => $jobs->id, 'name' => $jobs->name, 'arguments' => $jobs->arguments, 'job_key' => $jobs->job_key]));

            if ($found === null) {
                return false;
            }

            $row = new Row($found);
            $id = $row->text('id');
            $this->connection->execute((new Rows())->from($jobs)->where($jobs->id->equals($id))->delete($jobs));
            $this->connection->execute($this->inserted(new NewJob($id, $row->text('name'), $row->text('arguments'), $row->textOrNull('job_key'), $at), $attempts, $error)->onConflictDoNothing(['name', 'place']));

            return true;
        });
    }

    private function changes(DeleteQuery|UpdateQuery $query): bool
    {
        return $this->whole(fn(): int => $this->connection->execute($query)) === 1;
    }

    /**
     * Alone it is a transaction of its own, repeated after a deadlock: MySQL locks a row in every index, so even one
     * statement may meet others. In a transaction of the project only that can be repeated, by who has begun it.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    private function whole(Closure $work): mixed
    {
        return $this->connection->inTransaction()
            ? $work()
            // at a stricter level MySQL locks what stands between the rows too
            : $this->connection->transaction(static fn(): mixed => $work(), IsolationLevel::ReadCommitted, attempts: self::ATTEMPTS);
    }

    private function inserted(NewJob $job, int $attempts, ?string $error): InsertQuery
    {
        return (new Rows())->insert($this->tables->jobs, [
            'id' => $job->id,
            'name' => $job->name,
            'arguments' => $job->arguments,
            'job_key' => $job->key,
            'place' => $job->key === null ? $job->id : hash('sha256', $job->key), // to the letter, whatever the database thinks of letters
            'at' => $job->at,
            'attempts' => $attempts,
            'error' => $error,
        ]);
    }

    private function own(TakenJob $job): BooleanType
    {
        return $this->tables->jobs->id->equals($job->id)->and($this->tables->jobs->token->equals($job->token));
    }

    private function failedOne(string $id): BooleanType
    {
        return $this->tables->jobs->id->equals($id)->and($this->tables->jobs->failed_at->isNull()->not());
    }
}
