<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Health;

use EugeneErg\Framework\Modules\HealthChecks;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/** @internal */
final readonly class ShowHealth implements RequestHandlerInterface
{
    public function __construct(private HealthChecks $checks, private LoggerInterface $log, private ResponseFactoryInterface $responses, private StreamFactoryInterface $streams) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $isBroken = false;

        foreach ($this->checks->findings() as $finding) {
            if ($finding->reason !== null) { // the warnings would fill the log: they are for the console
                $isBroken = true;
                $this->log->error("health: {$finding->text()}", ['exception' => $finding->reason]);
            }
        }

        return $this->responses->createResponse($isBroken ? 503 : 200)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withBody($this->streams->createStream($isBroken ? '{"status":"broken"}' : '{"status":"ok"}'))
        ;
    }
}
