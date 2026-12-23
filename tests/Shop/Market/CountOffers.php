<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;

#[Command('offers:count', 'Tells who names the offers')]
final readonly class CountOffers
{
    public function __construct(private Offers $offers) {}

    public function __invoke(Output $output): int
    {
        $output->line($this->offers->names::class);

        return 7;
    }
}
