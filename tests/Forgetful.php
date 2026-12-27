<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use EugeneErg\Uploads\Contracts\Bytes;
use Override;
use RuntimeException;

/** Says that it has written, and has not. */
final class Forgetful implements Bytes
{
    /** @var list<string> */
    public array $written = [];

    /** @var list<string> */
    public array $deleted = [];

    #[Override]
    public function write(string $id, int $offset, $piece): void
    {
        $this->written[] = $id;
    }

    #[Override]
    public function read(string $id)
    {
        $nothing = fopen('php://temp', 'r');

        return $nothing === false ? throw new RuntimeException('There is no memory.') : $nothing;
    }

    #[Override]
    public function delete(string $id): void
    {
        $this->deleted[] = $id;
    }
}
