<?php

declare(strict_types=1);

use EugeneErg\Framework\Tests\SignIn\Repositories;
use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;

// One server process: a line of the input is what to ask and the number of the process, a line of the output is the answer.
require __DIR__ . '/../../vendor/autoload.php';

$repositories = new Repositories(new Database(Driver::from((string) getenv('DRIVER'))));

echo "ready\n";

while (($line = fgets(STDIN)) !== false) {
    $parts = explode(' ', trim($line), 2);
    echo json_encode([$repositories->ask($parts[0], (int) trim($parts[1] ?? '', '[]'))]), "\n";
}
