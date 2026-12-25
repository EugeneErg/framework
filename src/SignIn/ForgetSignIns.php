<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Source\Rows;
use Psr\Clock\ClockInterface;

/** @internal */
#[Command('sign-in:forget', 'Removes the codes, the attempts and the sessions nobody needs any more; run it every day')]
final readonly class ForgetSignIns
{
    public function __construct(private Connection $connection, private SignInTables $tables, private SessionTable $sessions, private ClockInterface $clock) {}

    public function __invoke(ForgetArguments $arguments, Output $output): void
    {
        $now = $this->clock->now();
        $before = $now->setTimestamp($now->getTimestamp() - $arguments->days * 86_400);
        $removed = 0;

        // the limits look at the codes and the attempts of the past, so these are kept longer than they are of use
        foreach ([
            [$this->tables->challenges, 'created_at', $before],
            [$this->tables->attempts, 'created_at', $before],
            [$this->tables->limits, 'used_at', $before],
            [$this->tables->authorizations, 'expires_at', $now],
            [$this->tables->requests, 'expires_at', $now],
            [$this->sessions->sessions, 'expires_at', $now],
        ] as [$table, $column, $moment]) {
            $removed += $this->connection->execute((new Rows())->from($table)->where($table->getDateTime($column)->less($moment))->delete($table));
        }

        $output->line("Removed: {$removed}.");
    }
}
