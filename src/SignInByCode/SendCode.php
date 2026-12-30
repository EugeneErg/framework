<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\Problems\Error;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertHttp\Psr\ResponseWriter;
use EugeneErg\Auths\Exceptions\TooManyChallengesException;
use EugeneErg\Auths\Otp\Otp;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Framework\Http\InvalidRequest;
use EugeneErg\Framework\Http\Requests;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Sends a code. By the answer nobody learns whether the address has a user.
 *
 * @internal
 */
final readonly class SendCode implements RequestHandlerInterface
{
    public function __construct(private Requests $requests, private Addresses $addresses, private Otp $otp, private ResponseWriter $answers) {}

    /**
     * @throws InvalidRequest
     * @throws TooManyCodes
     */
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $address = $this->addresses->normal($this->requests->read($request, AskedCode::class)->address)
            ?? throw new InvalidRequest(Problem::invalid([new Error('body', '/address', 'address', 'A code cannot be sent there.')]));

        try {
            $sent = $this->otp->start(new ChannelAddress($address), new Action(LetIn::ACTION));
        } catch (TooManyChallengesException) {
            throw new TooManyCodes('Too many codes were sent there. Try again later.');
        }

        return $this->answers->write(Output::of(new SentCode($sent->id->value)));
    }
}
