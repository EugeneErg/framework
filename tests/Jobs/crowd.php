<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Jobs;

use EugeneErg\Framework\Jobs\DatabaseStore;
use EugeneErg\Framework\Jobs\JobTables;
use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Jobs\NewJob;
use DateTimeImmutable;
use LogicException;

// One of a crowd: a giver adds jobs, a worker does them until there are none for a while.
require __DIR__ . '/../../vendor/autoload.php';

$database = new Database(Driver::from((string) getenv('DRIVER')));
$connection = $database->connection;
$store = new DatabaseStore($connection, new JobTables());
$past = new DateTimeImmutable('-1 second');
$role = $argv[1] ?? '';
$name = $argv[2] ?? '';

if ($role === 'giver') {
    for ($number = 0; $number < 50; ++$number) {
        $connection->transaction(static function () use ($store, $number, $past, $name): void {
            $store->add(new NewJob(bin2hex(random_bytes(16)), 'mail', "{$name} {$number}", null, $past));
            $store->add(new NewJob(bin2hex(random_bytes(16)), 'mail', 'the same', 'key', $past));
        }, attempts: 50);
    }

    exit;
}

for ($empty = 0; $empty < 100;) {
    $job = $store->take(['mail' => 60], new DateTimeImmutable());

    if ($job === null) {
        ++$empty;
        usleep(10_000);
    } elseif ($job->attempt === 1 && random_int(0, 5) === 0) {
        $empty = 0;
        $store->again($job, $past, 'It has failed.');
    } else {
        $empty = 0;
        $connection->transaction(static function () use ($database, $store, $job): void {
            $statement = $database->pdo->prepare('INSERT INTO did VALUES (?)');
            $isWritten = $statement !== false && $statement->execute([$job->arguments]);

            if (!$isWritten || !$store->done($job)) {
                throw new LogicException("{$job->arguments} is lost.");
            }
        }, attempts: 50);
    }
}
