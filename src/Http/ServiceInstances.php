<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertContainer\Container;
use EugeneErg\Sync\Contracts\Instances;
use Override;

/**
 * The container of the application for sync.
 *
 * @internal
 */
final readonly class ServiceInstances implements Instances
{
    public function __construct(private Container $services) {}

    #[Override]
    public function get(string $class): object
    {
        return $this->services->get($class);
    }
}
