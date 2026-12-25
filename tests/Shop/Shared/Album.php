<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Shared;

use EugeneErg\Uploads\Uploads;

/** A class of the application that keeps files. */
final readonly class Album
{
    public function __construct(public Uploads $uploads) {}
}
