<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use EugeneErg\Auths\Otp\ChallengeRepositoryInterface;
use EugeneErg\Auths\Otp\CodeSenderInterface;
use EugeneErg\Auths\Otp\Otp;
use EugeneErg\Auths\Otp\OtpPolicy;
use EugeneErg\Auths\ValueObjects\ProviderType;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Http\WebModule;
use EugeneErg\Framework\Module;
use EugeneErg\Framework\SignIn\SignInModule;
use EugeneErg\Framework\SignIn\SignedIn;
use EugeneErg\Framework\SignIn\SignedInByCookie;
use EugeneErg\Router\ForEveryone;
use Override;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * A code is sent to an address, and whoever enters it is let in; a new address is a new user. It stands on SignInModule,
 * and offers what an application may want another way: Users, Addresses and CodeSenderInterface.
 */
final readonly class SignInByCodeModule implements Module
{
    /**
     * @param string $type       of the addresses, as it is written down: a user may have an email and a phone
     * @param string $in         "POST /sign-in/code" sends a code, "POST /sign-in" takes it
     * @param string $out        "POST /sign-out" ends the session
     * @param bool   $isByCookie whether the token goes in a cookie that the scripts of a page do not see. Sync has one
     *                           place to look for it, so bind TokenSource to SessionCookie then
     */
    public function __construct(private string $type = 'email', private string $in = '/sign-in', private string $out = '/sign-out', private bool $isByCookie = false) {}

    #[Override]
    public function define(Definition $module): void
    {
        $type = $this->type;
        $module->uses(SignInModule::class, WebModule::class);
        $module->settings(CodeSettings::class);
        $module->offer(Users::class, Anybody::class);
        $module->offer(Addresses::class, Emails::class);
        $module->offer(CodeSenderInterface::class, static fn(SenderSettings $settings, LoggerInterface $log): CodeSenderInterface => match ($settings->by) {
            CodesBy::Mail => new CodesByMail($settings->from),
            CodesBy::Log => new CodesToLog($log),
        }, SenderSettings::class);
        $module->share(Users::class, Addresses::class); // so that another module may tell how to make them
        $module->bind(Otp::class, static fn(CodeSenderInterface $sender, ChallengeRepositoryInterface $challenges, ClockInterface $clock, CodeSettings $settings, OtpPolicy $policy): Otp => new Otp(new ProviderType($type), $sender, $challenges, $clock, $settings->secret->reveal(), $policy));
        $module->bind(LetIn::class, ['isByCookie' => $this->isByCookie]);
        $module->bind(LetOut::class, ['isByCookie' => $this->isByCookie]);
        $module->route('POST', "{$this->in}/code", SendCode::class, new ForEveryone());
        $module->route('POST', $this->in, LetIn::class, new ForEveryone());
        $module->route('POST', $this->out, LetOut::class, $this->isByCookie ? SignedInByCookie::class : SignedIn::class);
    }
}
