<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use EugeneErg\AssertContainer\Problem;

/** What {@see App::check()} tells. */
final readonly class Report
{
    /**
     * @param list<Problem> $problems  what is wrong
     * @param list<Problem> $unchecked what is seen only when the services are made
     */
    public function __construct(public array $problems, public array $unchecked) {}
}
