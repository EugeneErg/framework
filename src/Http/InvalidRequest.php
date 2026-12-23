<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertHttp\Attributes\Status;
use EugeneErg\AssertHttp\Problems\Failure;
use EugeneErg\AssertHttp\Problems\Problem;
use Override;
use RuntimeException;

/** The input breaks the rules of its class, or cannot be read. */
#[Status(422)]
final class InvalidRequest extends RuntimeException implements Failure
{
    public function __construct(private readonly Problem $problem)
    {
        parent::__construct($problem->detail ?? $problem->title);
    }

    #[Override]
    public function problem(): Problem
    {
        return $this->problem;
    }
}
