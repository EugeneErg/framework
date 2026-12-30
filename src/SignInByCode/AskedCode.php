<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

/** @internal */
final readonly class AskedCode
{
    public function __construct(public string $address) {}
}
