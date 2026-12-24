<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Router\Group;
use EugeneErg\Router\RouteGroup;
use Override;

/** What is behind the door. */
final readonly class RoomRoutes implements RouteGroup
{
    public function __construct(private string $path) {}

    #[Override]
    public function define(Group $routes): void
    {
        $routes->get($this->path, Inside::class);
        $routes->post($this->path, Inside::class);
    }
}
