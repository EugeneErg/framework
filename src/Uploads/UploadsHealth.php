<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Uploads;

use EugeneErg\Framework\HealthCheck;
use EugeneErg\Uploads\Contracts\Bytes;
use Override;
use RuntimeException;

/**
 * Writes a small file and removes it: a disk may be full, or belong to another user.
 *
 * @internal
 */
final readonly class UploadsHealth implements HealthCheck
{
    public function __construct(private Bytes $bytes) {}

    #[Override]
    public function check(): null
    {
        $piece = fopen('php://temp', 'w+');

        if ($piece === false) {
            throw new RuntimeException('There is no memory for a file.'); // @codeCoverageIgnore
        }

        fwrite($piece, 'health');
        rewind($piece);
        $id = bin2hex(random_bytes(16));

        try {
            $this->bytes->write($id, 0, $piece);

            if (stream_get_contents($this->bytes->read($id)) !== 'health') {
                throw new RuntimeException('A file is not read as it was written.');
            }
        } finally {
            $this->bytes->delete($id);
        }

        return null;
    }
}
