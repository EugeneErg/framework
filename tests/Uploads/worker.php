<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Uploads;

use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Framework\Uploads\DatabaseRecords;
use EugeneErg\Framework\Uploads\UploadTable;
use EugeneErg\Uploads\Upload;
use DateTimeImmutable;

// One server process: a line of the input is what to ask, a line of the output is the answer.
require __DIR__ . '/../../vendor/autoload.php';

$connection = (new Database(Driver::from((string) getenv('DRIVER'))))->connection;
$records = new DatabaseRecords($connection, new UploadTable());

echo "ready\n";

while (($line = fgets(STDIN)) !== false) {
    $answer = false;

    switch (explode(' ', trim($line))[0]) {
        case 'add':
            $answer = $records->add(new Upload(bin2hex(random_bytes(16)), 'anna', 'cat', 8, 0, '', new DateTimeImmutable('+1 day')));

            break;

        case 'grow':
            $records->change(md5('a'), static function (Upload $upload) use (&$answer): Upload {
                $answer = $upload->offset === 0;
                usleep(20_000); // a piece is being written

                return $answer ? $upload->grown(1, new DateTimeImmutable('+1 day')) : $upload;
            });

            break;

        case 'keepSlowly':
            $connection->begin();
            $answer = $records->change(md5('a'), static fn(Upload $upload): Upload => $upload->kept())?->isKept();
            echo json_encode([$answer]), "\n";
            usleep(300_000);
            $connection->commit();

            continue 2;
    }

    echo json_encode([$answer]), "\n";
}
