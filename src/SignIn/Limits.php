<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use DateTimeImmutable;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Enum\IsolationLevel;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\Statement;
use EugeneErg\Preparer\Source\Rows;
use LogicException;

/**
 * Holds a limit for those who come at the same moment: they wait for one another, so each sees what the others have added.
 *
 * @internal
 */
final readonly class Limits
{
    public function __construct(private Connection $connection, private SignInTables $tables) {}

    /**
     * @param string    $name  whose limit it is
     * @param Statement $count how many there are already
     *
     * @return bool whether it was added
     */
    public function add(string $name, DateTimeImmutable $now, Statement $count, int $limit, InsertQuery $new): bool
    {
        $this->demandNoTransaction();

        return $this->connection->transaction(function () use ($name, $now, $count, $limit, $new): bool {
            // @infection-ignore-all AtOnceCase sees it, but in processes of its own, where there is no mutant
            // the others wait at this row until the end of the transaction; READ COMMITTED sees then what the last one has added
            $this->connection->execute((new Rows())->insert($this->tables->limits, ['name' => hash('sha256', $name), 'used_at' => $now])
                ->onConflictUpdate(['name'], ['used_at' => $now]));

            return $this->connection->fetchValue($count) < $limit && $this->connection->execute($new) === 1;
        }, IsolationLevel::ReadCommitted, attempts: 5);
    }

    /**
     * What is counted in a transaction is forgotten when it is rolled back, and a guess would cost nothing.
     *
     * @throws LogicException
     */
    public function demandNoTransaction(): void
    {
        if ($this->connection->inTransaction()) {
            throw new LogicException('Check a code or a password outside of a transaction: rolled back, it would forget the attempt, and there would be no limit of them.');
        }
    }
}
