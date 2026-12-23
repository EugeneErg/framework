<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Sync;

use EugeneErg\Framework\Database\Row;
use DateTimeImmutable;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Query\DeleteQuery;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\SelectQuery;
use EugeneErg\Preparer\Query\UpdateQuery;
use EugeneErg\Preparer\Source\Table;
use EugeneErg\Preparer\Type\BooleanType;
use EugeneErg\Sync\Commands\CommandId;
use EugeneErg\Sync\Commands\Entry;
use EugeneErg\Sync\Commands\TempId;
use EugeneErg\Sync\Contracts\Journal;
use LogicException;
use Override;
use Psr\Clock\ClockInterface;

/** The journal of commands in the database of the project, so that it is kept together with the data. */
final readonly class DatabaseJournal implements Journal
{
    public function __construct(private Connection $connection, private SyncTables $tables, private ClockInterface $clock) {}

    #[Override]
    public function begin(CommandId $id): ?Entry
    {
        // the same command from another process waits at this row until the first one ends
        $isNew = $this->connection->execute((new InsertQuery($this->tables->commands))
            ->set([
                'account' => $id->account,
                'client' => $id->client,
                'seq' => $id->seq,
                'created_at' => $this->clock->now(),
            ])
            ->onConflictDoNothing('account', 'client', 'seq')) === 1;

        return $isNew ? null : $this->find($id) ?? throw new LogicException("The command {$id->seq} was begun and never finished.");
    }

    #[Override]
    public function finish(CommandId $id, Entry $entry): void
    {
        $commands = $this->tables->commands;
        $finished = $this->connection->execute((new UpdateQuery($commands))
            ->set(['hash' => $entry->hash, 'content' => $entry->content])
            ->where(self::is($commands, $id)));

        if ($finished !== 1) {
            throw new LogicException("The command {$id->seq} was finished, but never begun.");
        }
    }

    #[Override]
    public function find(CommandId $id): ?Entry
    {
        $commands = $this->tables->commands;
        $row = $this->connection->fetchOne((new SelectQuery())
            ->from($commands)
            ->where(self::is($commands, $id))
            ->select(['hash' => $commands->hash, 'content' => $commands->content]));

        return $row === null ? null : self::entry(new Row($row));
    }

    #[Override]
    public function finished(string $account, string $client, int $since, array $waiting): iterable
    {
        $commands = $this->tables->commands;
        $asked = $commands->seq->greater($since);
        $rows = $this->connection->fetchAll((new SelectQuery())
            ->from($commands)
            ->where($commands->account->equals($account)->and($commands->client->equals($client)))
            ->where($waiting === [] ? $asked : $asked->or($commands->seq->in(...$waiting)))
            ->orderBy($commands->seq)
            ->select(['seq' => $commands->seq, 'hash' => $commands->hash, 'content' => $commands->content]));

        foreach ($rows as $values) {
            $row = new Row($values);
            $entry = self::entry($row);

            if ($entry !== null) {
                yield $row->integer('seq') => $entry;
            }
        }
    }

    #[Override]
    public function tempId(string $account, string $client, string $tempId): ?TempId
    {
        $ids = $this->tables->ids;
        $values = $this->connection->fetchOne((new SelectQuery())
            ->from($ids)
            ->where($ids->account->equals($account)->and($ids->client->equals($client), $ids->temp_id->equals($tempId)))
            ->select(['type' => $ids->type, 'real_id' => $ids->real_id]));

        if ($values === null) {
            return null;
        }

        $row = new Row($values);

        return new TempId($row->text('type'), $tempId, $row->textOrNull('real_id'));
    }

    #[Override]
    public function remember(string $account, string $client, TempId $pair): void
    {
        $this->connection->execute((new InsertQuery($this->tables->ids))->set([
            'account' => $account,
            'client' => $client,
            'temp_id' => $pair->tempId,
            'type' => $pair->type,
            'real_id' => $pair->realId,
            'created_at' => $this->clock->now(),
        ]));
    }

    /** Removes what is older than the moment; a client must not repeat a command after that. */
    public function forget(DateTimeImmutable $before): int
    {
        $removed = 0;

        foreach ([$this->tables->commands, $this->tables->ids] as $table) {
            $removed += $this->connection->execute((new DeleteQuery($table))->where($table->getDateTime('created_at')->less($before)));
        }

        return $removed;
    }

    private static function is(Table $commands, CommandId $id): BooleanType
    {
        return $commands->account->equals($id->account)->and($commands->client->equals($id->client), $commands->seq->equals($id->seq));
    }

    /** Null while the command is being done. */
    private static function entry(Row $row): ?Entry
    {
        $content = $row->textOrNull('content');

        return $content === null ? null : new Entry($row->text('hash'), $content);
    }
}
