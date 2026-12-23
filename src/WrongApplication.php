<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use EugeneErg\AssertContainer\Problem;
use LogicException;

/** The application cannot start: its modules do not agree, or the environment is not what the settings need. */
final class WrongApplication extends LogicException
{
    /** @param list<Problem> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(Problem::texts($problems));
    }
}
