<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

/**
 * A part of the application. It owns the classes of its namespace, names all it gives to the application, and takes
 * from other modules only what they share.
 */
interface Module
{
    public function define(Definition $module): void;
}
