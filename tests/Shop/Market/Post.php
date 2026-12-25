<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Jobs\Attributes\Every;
use EugeneErg\Jobs\Attributes\Job;
use EugeneErg\Jobs\GiveUp;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;
use EugeneErg\PreparerPdo\Connection;

/** Writes letters into the table of the test; nobody lives at "nowhere". */
final readonly class Post
{
    public function __construct(private Connection $connection) {}

    #[Job('letter', attempts: 2)]
    public function send(Letter $letter): void
    {
        if ($letter->to === 'nowhere') {
            throw new GiveUp('Nobody lives there.');
        }

        $this->write($letter->to);
    }

    #[Job('count', queue: 'night')]
    #[Every('0 4 * * *')]
    public function count(CountLetters $letters): void
    {
        $this->write('counted by ' . $letters::class);
    }

    public static function letters(): Table
    {
        return new Table('letters', columns: ['whom' => Column::text()]);
    }

    private function write(string $whom): void
    {
        $this->connection->execute((new InsertQuery(self::letters()))->set(['whom' => $whom]));
    }
}
