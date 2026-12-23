<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Modules;

/**
 * One key for all the ways PHP lets to write a name of a class. No class is loaded for it: an application starts with
 * the names of all its services, and needs few of them.
 *
 * @internal
 */
final class ClassKey
{
    public static function of(string $class): string
    {
        return strtolower(ltrim($class, '\\'));
    }
}
