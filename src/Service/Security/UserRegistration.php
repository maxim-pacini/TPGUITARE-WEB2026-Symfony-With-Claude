<?php

declare(strict_types=1);

namespace App\Service\Security;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Exception\EmailAlreadyUsedException;
use App\Exception\TooManyRegistrationsException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class UserRegistration
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire(service: 'limiter.registration')]
        private readonly RateLimiterFactoryInterface $registrationLimiter,
        #[Autowire(service: 'limiter.registration_attempt')]
        private readonly RateLimiterFactoryInterface $attemptLimiter,
    ) {
    }

    /**
     * Compte une soumission du formulaire (valide ou non), à appeler AVANT la validation.
     *
     * @throws TooManyRegistrationsException limite de soumissions atteinte
     */
    public function registerAttempt(?string $clientIp): void
    {
        $limit = $this->attemptLimiter->create($clientIp ?? 'inconnue')->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRegistrationsException($limit->getRetryAfter());
        }
    }

    /**
     * Crée et persiste un compte actif (ROLE_USER) ; efface le mot de passe en clair du DTO.
     *
     * @param string|null $clientIp si fournie, applique la limitation d'inscriptions par adresse IP
     *
     * @throws TooManyRegistrationsException limite d'inscriptions atteinte
     * @throws EmailAlreadyUsedException     email déjà pris (y compris en cas d'inscriptions concurrentes)
     */
    public function register(RegistrationData $data, ?string $clientIp = null): User
    {
        if (null !== $clientIp) {
            $limit = $this->registrationLimiter->create($clientIp)->consume();
            if (!$limit->isAccepted()) {
                $data->clearPassword();

                throw new TooManyRegistrationsException($limit->getRetryAfter());
            }
        }

        $user = new User($data->email, $data->firstName, $data->lastName);
        $user->setPassword($this->passwordHasher->hashPassword($user, $data->plainPassword));
        $data->clearPassword();

        try {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Inscription concurrente : la contrainte d'unicité en base fait foi. Le gestionnaire d'entités est fermé après cette exception.
            throw new EmailAlreadyUsedException($e);
        }

        return $user;
    }
}
