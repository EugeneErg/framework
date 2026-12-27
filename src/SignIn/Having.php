<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\AssertContainer\Container;
use EugeneErg\Router\Access;
use EugeneErg\Router\Caller;
use EugeneErg\Router\Decision;
use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Right;
use EugeneErg\Sessions\Session;
use LogicException;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * For those who have a right, the same that #[Needs] of sync names. Who has not signed in gets 401, and who has no such
 * right 403. The handler gets by {@see Caller::of()} what $by gives.
 */
final readonly class Having implements Access
{
    /**
     * @param class-string<Right>  $right
     * @param class-string<Access> $by    how it is known who asks
     */
    public function __construct(public string $right, public string $by = SignedIn::class, private ?Container $services = null) {}

    /** @internal the application gives the services when the first request comes */
    public function with(Container $services): self
    {
        return new self($this->right, $this->by, $services);
    }

    /** @throws ContainerExceptionInterface when the services were not checked */
    #[Override]
    public function decide(ServerRequestInterface $request): Caller|Decision
    {
        $services = $this->services ?? throw new LogicException('The access is given to a route of a module, and is not asked by itself.');
        $caller = $services->get($this->by)->decide($request);

        if ($caller === Decision::Unauthenticated || $caller === Decision::Forbidden) {
            return $caller;
        }

        $who = $caller instanceof Caller ? $caller->who : null;
        $account = match (true) {
            $who instanceof Account => $who,
            $who instanceof Session => new Account($who->owner),
            $who === null => null, // it is open to guests, and a guest has no rights
            default => throw new LogicException("{$this->by} must tell who asks by a Session or an Account to have his rights asked for, " . get_debug_type($who) . ' given.'),
        };

        if ($account === null) {
            return Decision::Unauthenticated;
        }

        return $services->get($this->right)->has($account) ? $caller : Decision::Forbidden;
    }
}
