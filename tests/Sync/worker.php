<?php

declare(strict_types=1);

use EugeneErg\Framework\Sync\DatabaseJournal;
use EugeneErg\Framework\Sync\DatabaseMarks;
use EugeneErg\Framework\Sync\DatabaseWork;
use EugeneErg\Framework\Tests\Sync\Counters;
use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Framework\Tests\Sync\Watch;
use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Instances;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\Sync;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;

// One server process: a line of the input is a path and a body, a line of the output is the answer.
require __DIR__ . '/../../vendor/autoload.php';

$database = new Database(Driver::from((string) getenv('DRIVER')));
$counters = new Counters($database);
$psr17 = new Psr17Factory();
$sync = new Sync(
    Compiler::compile([Counters::class]),
    new class implements Accounts {
        #[Override]
        public function current(ServerRequestInterface $request): Account
        {
            return new Account('anna');
        }
    },
    new readonly class ($counters) implements Instances {
        public function __construct(private Counters $counters) {}

        #[Override]
        public function get(string $class): object
        {
            return $this->counters instanceof $class ? $this->counters : throw new LogicException("There is no {$class}.");
        }
    },
    $psr17,
    $psr17,
    'the secret of the tests',
    work: new DatabaseWork($database->connection),
    marks: new DatabaseMarks($database->connection, $database->tables, new Watch()),
    journal: new DatabaseJournal($database->connection, $database->tables, new Watch()),
    debug: true,
);

echo "ready\n";

while (($line = fgets(STDIN)) !== false) {
    $parts = explode(' ', trim($line), 2);
    [$path, $body] = [$parts[0], $parts[1] ?? ''];
    echo $sync->handle(new ServerRequest('POST', "/sync/{$path}", ['Sync-Protocol' => '1'], $body))->getBody(), "\n";
}
