<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use EugeneErg\Assert\Attributes as A;

/** @internal */
final readonly class EnteredCode
{
    public function __construct(#[A\Length(min: 1, max: 64)] public string $id, #[A\Regex('/^\d{1,20}$/D')] public string $code) {}
}
