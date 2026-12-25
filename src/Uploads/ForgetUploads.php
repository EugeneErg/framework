<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Uploads;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Uploads\Uploads;
use RuntimeException;

/** @internal */
#[Command('uploads:forget', 'Removes the files that nobody has kept, and those that were dropped; run it every day')]
final readonly class ForgetUploads
{
    public function __construct(private Uploads $uploads) {}

    /** @throws RuntimeException when a file could not be deleted */
    public function __invoke(Output $output): void
    {
        $output->line("Files: {$this->uploads->forget()}.");
    }
}
