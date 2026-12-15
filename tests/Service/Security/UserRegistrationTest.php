<?php

declare(strict_types=1);

namespace App\Tests\Service\Security;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Service\Security\UserRegistration;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class UserRegistrationTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function donnees(): RegistrationData
    {
        $donnees = new RegistrationData();
        $donnees->firstName = 'Django';
        $donnees->lastName = 'Reinhardt';
        $donnees->email = 'Django@Example.TEST';
        $donnees->plainPassword = 'manouche-1910-gypsy';

        return $donnees;
    }

    public function testLeMotDePasseEstHache(): void
    {
        $utilisateur = self::getContainer()->get(UserRegistration::class)->register($this->donnees());

        self::assertNotSame('manouche-1910-gypsy', $utilisateur->getPassword(), 'Le mot de passe ne doit pas être stocké en clair.');
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($utilisateur, 'manouche-1910-gypsy'));
    }

    public function testLeMotDePasseEnClairEstEffaceDuDto(): void
    {
        $donnees = $this->donnees();

        self::getContainer()->get(UserRegistration::class)->register($donnees);

        self::assertSame('', $donnees->plainPassword, 'Le DTO ne doit plus contenir le mot de passe en clair.');
    }

    public function testLUtilisateurEstPersisteAvecEmailEnMinuscules(): void
    {
        $utilisateur = self::getContainer()->get(UserRegistration::class)->register($this->donnees());

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $relu = $em->getRepository(User::class)->find($utilisateur->getId());

        self::assertNotNull($relu, 'Le compte doit être persisté.');
        self::assertSame('django@example.test', $relu->getEmail());
        self::assertSame('Django', $relu->getFirstName());
        self::assertSame('Reinhardt', $relu->getLastName());
    }

    public function testLeRoleParDefautEstRoleUser(): void
    {
        $utilisateur = self::getContainer()->get(UserRegistration::class)->register($this->donnees());

        self::assertSame(['ROLE_USER'], $utilisateur->getRoles());
    }
}
