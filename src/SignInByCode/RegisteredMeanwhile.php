<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use RuntimeException;

/**
 * The same person has entered another code of his at the same moment.
 *
 * @internal
 */
final class RegisteredMeanwhile extends RuntimeException {}
