<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire d'inscription. Le mot de passe en clair ne vit que dans ce DTO
 * et n'atteint jamais l'entité.
 *
 * Les hooks « set » acceptent null (champ de formulaire vide) et normalisent la valeur avant validation :
 * l'email est nettoyé et passé en minuscules pour que UniqueEntity compare la valeur réellement stockée.
 */
#[UniqueEntity(fields: ['email'], entityClass: User::class, message: 'Un compte existe déjà avec cet email.', errorPath: 'email')]
final class RegistrationData
{
    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Assert\Length(max: 100)]
    public string $firstName = '' {
        set(?string $value) => trim($value ?? '');
    }

    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 100)]
    public string $lastName = '' {
        set(?string $value) => trim($value ?? '');
    }

    #[Assert\NotBlank(message: "L'email est obligatoire.")]
    #[Assert\Email(message: "Cet email n'est pas valide.")]
    #[Assert\Length(max: 180)]
    public string $email = '' {
        set(?string $value) => mb_strtolower(trim($value ?? ''));
    }

    #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
    #[Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.', maxMessage: 'Le mot de passe est trop long.')]
    #[Assert\NotCompromisedPassword(message: 'Ce mot de passe figure dans une fuite de données connue ; choisissez-en un autre.')]
    public string $plainPassword = '' {
        set(?string $value) => $value ?? '';
    }

    public function clearPassword(): void
    {
        $this->plainPassword = '';
    }
}
