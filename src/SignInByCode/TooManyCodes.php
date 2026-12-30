<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use EugeneErg\AssertHttp\Attributes\Status;
use EugeneErg\AssertHttp\Problems\FailureException;

/** @internal */
#[Status(429)]
final class TooManyCodes extends FailureException {}
