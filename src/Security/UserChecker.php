<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuse l'authentification d'un compte bloqué (formulaire de connexion et cookie « se souvenir de moi »).
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    /**
     * Contrôle après la vérification du mot de passe : sans le bon mot de passe, un compte bloqué
     * est indiscernable d'un identifiant invalide. Appelé aussi pour le cookie « se souvenir de moi ».
     */
    public function checkPostAuth(UserInterface $user): void
    {
        if ($user instanceof User && $user->isBlocked()) {
            throw new CustomUserMessageAccountStatusException('Ce compte est bloqué.');
        }
    }
}
