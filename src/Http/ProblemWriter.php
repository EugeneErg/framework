<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertHttp\Problems\Problem;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * How every error is answered: a wrong input, an address that is not there or is closed, a failure. Bind a class of
 * yours when your clients expect another format than RFC 9457.
 */
interface ProblemWriter
{
    public function write(Problem $problem, ServerRequestInterface $request): ResponseInterface;
}
