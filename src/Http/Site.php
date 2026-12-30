<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\ErrorLog;
use EugeneErg\Framework\NumberedLog;
use EugeneErg\Framework\RequestNumber;
use Nyholm\Psr7\Response;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * The application as a visitor sees it: when it cannot start, that is told to the log, and to the visitor nothing but 500.
 *
 * @internal
 */
final readonly class Site implements RequestHandlerInterface
{
    public function __construct(private App $app, private Environment $environment) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->app->http($this->environment)->handle($request);
        } catch (Throwable $exception) {
            $number = new RequestNumber();
            $id = $number->begin($request);
            (new NumberedLog(new ErrorLog(), $number))->critical($exception->getMessage(), ['exception' => $exception]);

            return new Response(500, ['X-Request-Id' => $id]);
        }
    }
}
