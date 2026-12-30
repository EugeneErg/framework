<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

/** @internal */
final readonly class SentCode
{
    /** @param string $id to send back with the code */
    public function __construct(public string $id) {}
}
