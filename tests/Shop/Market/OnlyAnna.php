<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Router\Access;
use EugeneErg\Router\Decision;
use Override;
use Psr\Http\Message\ServerRequestInterface;

final readonly class OnlyAnna implements Access
{
    #[Override]
    public function decide(ServerRequestInterface $request): Decision
    {
        return $request->getHeaderLine('User') === 'anna' ? Decision::Allowed : Decision::Forbidden;
    }
}
