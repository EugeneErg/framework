<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Type;
use EugeneErg\Sync\Attributes\Version;

#[Type('counter')]
final readonly class CounterView
{
    public function __construct(#[Key] public int $id, #[Version] public int $revision, public string $title) {}
}
