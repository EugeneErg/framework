<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use DateTimeInterface;
use EugeneErg\Framework\HealthCheck;
use EugeneErg\Jobs\Contracts\Store;
use EugeneErg\Jobs\JobMethods;
use Override;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** @internal */
final readonly class JobsHealth implements HealthCheck
{
    /** @param int $lateAfter seconds */
    public function __construct(private Store $store, private JobMethods $methods, private ClockInterface $clock, private int $lateAfter) {}

    #[Override]
    public function check(): ?string
    {
        $since = $this->store instanceof Waiting ? $this->store->waitsSince(array_keys($this->methods->in())) : null;

        if ($since !== null && $since->getTimestamp() < $this->clock->now()->getTimestamp() - $this->lateAfter) {
            throw new RuntimeException("A job waits since {$since->format(DateTimeInterface::ATOM)}: jobs:work does not run, or has too much to do.");
        }

        // @infection-ignore-all one of them is enough
        return $this->store->failed(1) === [] ? null : 'Some jobs have failed and wait for you: php console jobs:failed.';
    }
}
