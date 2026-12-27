<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Sync\Attributes\ForGuests;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Reading\Context;

final readonly class Shelf
{
    public function __construct(private Offers $offers) {}

    /** @return list<OfferView> */
    #[Read('offers', OfferView::class), ForGuests]
    public function offers(Context $context): array
    {
        return [new OfferView($this->offers->names::class, $context->account->id ?? 'guest')];
    }
}
