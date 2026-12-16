<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    private function utilisateur(): User
    {
        return (new User('a@example.test', 'A', 'B'))->setPassword('hash');
    }

    public function testIsEqualToIdentique(): void
    {
        $u = $this->utilisateur();

        self::assertTrue($u->isEqualTo(clone $u));
    }

    public function testIsEqualToFauxSiBloque(): void
    {
        $u = $this->utilisateur();
        $bloque = clone $u;
        $bloque->setIsBlocked(true);

        self::assertFalse($u->isEqualTo($bloque), 'Un blocage doit invalider la session.');
    }

    public function testIsEqualToFauxSiMotDePasseChange(): void
    {
        $u = $this->utilisateur();
        $autre = clone $u;
        $autre->setPassword('autre-hash');

        self::assertFalse($u->isEqualTo($autre), 'Un changement de mot de passe doit invalider la session.');
    }

    public function testIsEqualToFauxSiAutreUtilisateur(): void
    {
        self::assertFalse($this->utilisateur()->isEqualTo($this->utilisateur()), 'Les identifiants UUID diffèrent.');
    }

    public function testEmailEstMisEnMinuscules(): void
    {
        self::assertSame('a@example.test', (new User('A@Example.TEST', 'A', 'B'))->getEmail());
    }

    public function testIsEqualToFauxSiLesRolesChangent(): void
    {
        $session = (new User('a@example.test', 'A', 'B'))->setRoles(['ROLE_ADMIN']);
        $recharge = (new User('a@example.test', 'A', 'B'))->setRoles([]);
        $this->memeId($session, $recharge);

        self::assertFalse($session->isEqualTo($recharge), 'Une rétrogradation de rôle doit invalider la session.');
    }

    public function testIsEqualToVraiSiLesMemesRolesSontDansUnAutreOrdre(): void
    {
        $a = (new User('a@example.test', 'A', 'B'))->setRoles(['ROLE_ADMIN', 'ROLE_EDITEUR']);
        $b = (new User('a@example.test', 'A', 'B'))->setRoles(['ROLE_EDITEUR', 'ROLE_ADMIN']);
        $this->memeId($a, $b);

        self::assertTrue($a->isEqualTo($b), "L'ordre des rôles ne doit pas compter.");
    }

    private function memeId(User $source, User $cible): void
    {
        $propriete = new \ReflectionProperty(User::class, 'id');
        $propriete->setValue($cible, $propriete->getValue($source));
    }
}
