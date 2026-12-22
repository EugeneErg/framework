<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\SelectQuery;
use EugeneErg\Preparer\Query\UpdateQuery;
use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Commands\Context;

/** The project of the tests: every command adds one to the revision and leaves a line. */
final readonly class Counters
{
    public function __construct(private Database $database) {}

    /**
     * @param list<int> $ids
     *
     * @return list<CounterView>
     */
    #[Lookup(CounterView::class)]
    public function counters(array $ids): array
    {
        $counters = $this->database->counters;
        $rows = $this->database->connection->fetchAll((new SelectQuery())
            ->from($counters)
            ->where($counters->getInteger('id')->in(...$ids))
            ->select(['id' => $counters->getInteger('id'), 'revision' => $counters->getInteger('revision'), 'title' => $counters->getString('title')]));
        $views = [];

        foreach ($rows as $row) {
            [$id, $revision, $title] = [$row['id'] ?? null, $row['revision'] ?? null, $row['title'] ?? null];

            if (\is_int($id) && \is_int($revision) && \is_string($title)) {
                $views[] = new CounterView($id, $revision, $title);
            }
        }

        return $views;
    }

    #[Command('add', anyVersion: true)]
    public function add(Touch $command, Context $context): void
    {
        $this->touch($command, $context);
    }

    #[Command('rename')]
    public function rename(Touch $command, Context $context): void
    {
        $this->touch($command, $context);
    }

    private function touch(Touch $command, Context $context): void
    {
        $counters = $this->database->counters;
        $this->database->connection->execute((new InsertQuery($this->database->lines))->set(['line' => $command->title]));
        usleep($command->slowly * 1000);
        $this->database->connection->execute((new UpdateQuery($counters))
            ->set(['revision' => $counters->getInteger('revision')->plus(1), 'title' => $command->title])
            ->where($counters->getInteger('id')->equals($command->id)));
        $context->changed("counter:{$command->id}");
    }
}
