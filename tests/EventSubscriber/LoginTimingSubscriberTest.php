<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Entity\User;
use App\EventSubscriber\LoginTimingSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

final class LoginTimingSubscriberTest extends TestCase
{
    private function evenement(AuthenticationException $exception): LoginFailureEvent
    {
        return new LoginFailureEvent($exception, $this->createStub(AuthenticatorInterface::class), new Request(), null, 'main');
    }

    public function testHachageFactifPourUtilisateurInconnu(): void
    {
        $hasher = $this->createMock(PasswordHasherInterface::class);
        $hasher->expects(self::once())->method('hash')->willReturn('hash-factice');
        $hasher->expects(self::never())->method('verify');
        $fabrique = $this->createMock(PasswordHasherFactoryInterface::class);
        $fabrique->expects(self::once())->method('getPasswordHasher')->with(User::class)->willReturn($hasher);

        (new LoginTimingSubscriber($fabrique))->onLoginFailure($this->evenement(new UserNotFoundException()));
    }

    public function testHachageFactifQuandLInconnuEstEnveloppeDansBadCredentials(): void
    {
        $hasher = $this->createMock(PasswordHasherInterface::class);
        $hasher->expects(self::once())->method('hash')->willReturn('hash-factice');
        $hasher->expects(self::never())->method('verify');
        $fabrique = $this->createStub(PasswordHasherFactoryInterface::class);
        $fabrique->method('getPasswordHasher')->willReturn($hasher);

        $exception = new BadCredentialsException('x', 0, new UserNotFoundException());
        (new LoginTimingSubscriber($fabrique))->onLoginFailure($this->evenement($exception));
    }

    public function testAucunHachageFactifPourUneAutreException(): void
    {
        $hasher = $this->createMock(PasswordHasherInterface::class);
        $hasher->expects(self::never())->method('hash');
        $fabrique = $this->createStub(PasswordHasherFactoryInterface::class);
        $fabrique->method('getPasswordHasher')->willReturn($hasher);

        (new LoginTimingSubscriber($fabrique))->onLoginFailure($this->evenement(new AuthenticationException()));
    }

    public function testAucunHachageFactifPourUnMauvaisMotDePasse(): void
    {
        $fabrique = $this->createMock(PasswordHasherFactoryInterface::class);
        $fabrique->expects(self::never())->method('getPasswordHasher');

        (new LoginTimingSubscriber($fabrique))->onLoginFailure($this->evenement(new BadCredentialsException()));
    }
}
