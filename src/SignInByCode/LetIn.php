<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\Psr\ResponseWriter;
use EugeneErg\Auths\Exceptions\VerificationFailedException;
use EugeneErg\Auths\Identity\AttachResult;
use EugeneErg\Auths\Identity\Identities;
use EugeneErg\Auths\Otp\ChallengeId;
use EugeneErg\Auths\Otp\Otp;
use EugeneErg\Auths\Proof;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\UserId;
use EugeneErg\Framework\Http\InvalidRequest;
use EugeneErg\Framework\Http\Requests;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Sessions\SessionCookie;
use EugeneErg\Sessions\Sessions;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Checks the code and starts a session.
 *
 * @internal
 */
final readonly class LetIn implements RequestHandlerInterface
{
    public const string ACTION = 'sign-in';

    public function __construct(
        private Requests $requests,
        private Otp $otp,
        private Identities $identities,
        private Users $users,
        private Connection $connection,
        private Sessions $sessions,
        private SessionCookie $cookie,
        private ResponseWriter $answers,
        private bool $isByCookie,
    ) {}

    /**
     * @throws InvalidRequest
     * @throws NotLetIn
     * @throws WrongCode
     */
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $entered = $this->requests->read($request, EnteredCode::class);

        try {
            // outside of a transaction: rolled back, it would forget the attempt
            $proof = $this->otp->verify(new ChallengeId($entered->id), $entered->code, new Action(self::ACTION));
        } catch (VerificationFailedException) {
            throw new WrongCode('The code is wrong or out of date.');
        }

        $user = $this->identities->ownerOf($proof) ?? $this->registered($proof);

        if ($user === null || !$this->users->mayEnter($user)) {
            throw new NotLetIn('You cannot sign in here.');
        }

        $started = $this->sessions->start($user->value);

        return $this->isByCookie
            ? $this->cookie->write($this->answers->write(Output::of(new EntranceByCookie($user->value))), $started)
            : $this->answers->write(Output::of(new Entrance($user->value, $started->token)));
    }

    private function registered(Proof $proof): ?UserId
    {
        try {
            return $this->connection->transaction(function () use ($proof): ?UserId {
                $user = $this->users->register($proof);

                if ($user !== null && $this->identities->attach($user, $proof) === AttachResult::OwnedByAnother) {
                    throw new RegisteredMeanwhile(); // so there is no second user
                }

                return $user;
            });
        } catch (RegisteredMeanwhile) {
            return $this->identities->ownerOf($proof);
        }
    }
}
