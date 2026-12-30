<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use Psr\Container\ContainerExceptionInterface;

/** The console of an application: {@see App::console()} gives it. */
interface Commands
{
    /**
     * @param list<string> $words as $argv has them
     *
     * @return int the exit code
     *
     * @throws ContainerExceptionInterface when the services were not checked
     */
    public function run(array $words): int;
}
