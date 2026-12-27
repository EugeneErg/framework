<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Modules;

use Throwable;

/** @internal */
final readonly class Finding
{
    /** @param null|Throwable $reason null when the site works in spite of it */
    public function __construct(public string $check, public string $message, public ?Throwable $reason = null) {}

    public function text(): string
    {
        return "{$this->check}: {$this->message}";
    }
}
