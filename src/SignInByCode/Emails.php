<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use Override;

final readonly class Emails implements Addresses
{
    #[Override]
    public function normal(string $written): ?string
    {
        $address = strtolower(trim($written));

        return filter_var($address, FILTER_VALIDATE_EMAIL) === false ? null : $address;
    }
}
