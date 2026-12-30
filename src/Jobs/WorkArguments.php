<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use EugeneErg\Assert\Attributes as A;
use EugeneErg\AssertConsole\Attributes\Argument;
use EugeneErg\AssertConsole\Attributes\Option;

/** @internal */
final readonly class WorkArguments
{
    /**
     * @param list<string>      $queues
     * @param null|positive-int $jobs
     * @param null|positive-int $seconds
     * @param positive-int      $megabytes
     * @param positive-int      $pause
     */
    public function __construct(
        #[Argument('of which queues; of all, when none is named')]
        public array $queues = [],
        #[Option('end when there is nothing to do; for cron')]
        public bool $once = false,
        #[Option('end after so many jobs'), A\GreaterThanOrEqual(1)]
        public ?int $jobs = null,
        #[Option('end after such a time, when the job of that moment is done'), A\GreaterThanOrEqual(1)]
        public ?int $seconds = null,
        #[Option('end when it has taken so much memory'), A\GreaterThanOrEqual(1)]
        public int $megabytes = 128,
        #[Option('seconds between the questions whether there is something to do'), A\GreaterThanOrEqual(1)]
        public int $pause = 1,
    ) {}
}
