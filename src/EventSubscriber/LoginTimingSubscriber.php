<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * Masque l'inexistence d'un compte par le temps de réponse : un échec « utilisateur inconnu » effectue
 * un hachage factice avec le même algorithme que pour un vrai compte.
 */
final class LoginTimingSubscriber
{
    public function __construct(private readonly PasswordHasherFactoryInterface $hasherFactory)
    {
    }

    #[AsEventListener(event: LoginFailureEvent::class)]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $exception = $event->getException();
        if (!$exception instanceof UserNotFoundException && !$exception->getPrevious() instanceof UserNotFoundException) {
            return;
        }

        // Un seul hachage coûte autant qu'une vérification (mêmes algorithme et coût). Rien n'est conservé
        // entre deux appels : avec php-fpm le service est reconstruit à chaque requête.
        $this->hasherFactory->getPasswordHasher(User::class)->hash('mot-de-passe-factice');
    }
}
