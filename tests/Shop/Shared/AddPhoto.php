<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Shared;

use EugeneErg\Sync\Attributes\File;

final readonly class AddPhoto
{
    public function __construct(#[File] public string $photo, public string $type = 'text/plain') {}
}
