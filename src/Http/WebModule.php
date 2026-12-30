<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use Nyholm\Psr7\Factory\Psr17Factory;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** What a site needs for its requests and answers: the messages of PSR-7 and the format of the errors. */
final readonly class WebModule implements Module
{
    /** @param float $slowAfter seconds: a request that took longer is told to the log */
    public function __construct(private float $slowAfter = 1.0) {}

    #[Override]
    public function define(Definition $module): void
    {
        $module->offer(ResponseFactoryInterface::class, Psr17Factory::class);
        $module->offer(StreamFactoryInterface::class, Psr17Factory::class);
        $module->offer(ProblemWriter::class, StandardProblems::class);
        $module->bind(SlowRequests::class, ['after' => $this->slowAfter]);
        $module->share(ResponseFactoryInterface::class, StreamFactoryInterface::class, ProblemWriter::class, Requests::class);
    }
}
