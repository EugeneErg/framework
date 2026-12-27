<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use Throwable;

/** Tells whether something the site cannot do without works now. It is asked every minute or so, so let it be quick. */
interface HealthCheck
{
    /**
     * @return null|string null when all is well, or what you should look at though the site works
     *
     * @throws Throwable when it does not work: any exception, and its message is for you and not for the visitors
     */
    public function check(): ?string;
}
