<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Health;

use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use EugeneErg\Router\ForEveryone;
use Override;

/**
 * An address for the service that watches the site: 200 while it works and 503 while it does not, and no word more, for
 * anybody may open it. What is wrong goes to the log, and "php console health" tells it. The checks are those that the
 * modules have named by health().
 */
final readonly class HealthModule implements Module
{
    public function __construct(private string $path = '/health') {}

    #[Override]
    public function define(Definition $module): void
    {
        $module->commands(TellHealth::class);
        $module->route('GET', $this->path, ShowHealth::class, new ForEveryone());
    }
}
