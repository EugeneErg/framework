<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

final readonly class AskedCode
{
    public function __construct(public string $address) {}
}
