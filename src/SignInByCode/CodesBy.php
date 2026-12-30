<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

/**
 * How a code goes to its owner. It has no default, so that nobody publishes a site which writes the codes to its log.
 *
 * @internal
 */
enum CodesBy: string
{
    case Mail = 'mail';

    /** To the log of the server, instead of a letter: for a computer where the site is made. */
    case Log = 'log';
}
