<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User;
use App\Security\UserChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

final class UserCheckerTest extends TestCase
{
    public function testCompteBloqueEstRefuseApresVerificationDuMotDePasse(): void
    {
        $utilisateur = (new User('a@example.test', 'A', 'B'))->setIsBlocked(true);

        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('Ce compte est bloqué.');

        (new UserChecker())->checkPostAuth($utilisateur);
    }

    public function testCheckPreAuthNAAucunEffetSurUnCompteBloque(): void
    {
        $this->expectNotToPerformAssertions();

        (new UserChecker())->checkPreAuth((new User('a@example.test', 'A', 'B'))->setIsBlocked(true));
    }

    public function testCompteActifEstAccepte(): void
    {
        $this->expectNotToPerformAssertions();

        (new UserChecker())->checkPreAuth(new User('a@example.test', 'A', 'B'));
        (new UserChecker())->checkPostAuth(new User('a@example.test', 'A', 'B'));
    }
}
