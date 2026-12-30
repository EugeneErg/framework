<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use DateTimeImmutable;

/** A store that can tell how long the jobs wait. One of your own may be it too, and then its health is checked. */
interface Waiting
{
    /**
     * @param list<string> $names the jobs that somebody is to do
     *
     * @return null|DateTimeImmutable since when the first of them could be taken, and nobody has done it; it may be in the
     *                                future, and null when none waits
     */
    public function waitsSince(array $names): ?DateTimeImmutable;
}
