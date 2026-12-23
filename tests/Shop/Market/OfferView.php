<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Type;

#[Type('offer')]
final readonly class OfferView
{
    public function __construct(#[Key] public string $id, public string $owner) {}
}
