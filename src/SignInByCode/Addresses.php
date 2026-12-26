<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

/** What addresses the codes go to. */
interface Addresses
{
    /**
     * One address must have one form, however it is written: it is by the form that a user is found.
     *
     * @return null|string null when it is no address, or codes are not sent there
     */
    public function normal(string $written): ?string;
}
