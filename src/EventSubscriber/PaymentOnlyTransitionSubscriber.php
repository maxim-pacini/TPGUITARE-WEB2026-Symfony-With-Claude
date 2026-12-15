<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Payment\PaymentProcessor;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\TransitionEvent;

/**
 * Réserve les transitions `pay` et `refund` à {@see PaymentProcessor} (audit étape 10, M2).
 *
 * Ces transitions décrémentent ou remettent le stock (abonnés `completed.*`) : hors du processeur, elles
 * s'exécuteraient sans verrou pessimiste ni transaction, et l'email partirait même après un rollback.
 * L'événement `transition` n'est émis que par `apply()` (pas par `can()` ni `getEnabledTransitions()`),
 * contrairement à une garde : `workflow_can()` des templates reste donc utilisable.
 */
final class PaymentOnlyTransitionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.transition.pay' => 'verifier',
            'workflow.order_process.transition.refund' => 'verifier',
        ];
    }

    public function verifier(TransitionEvent $event): void
    {
        if (!$event->getSubject() instanceof Order) {
            return;
        }

        if (true !== ($event->getContext()[PaymentProcessor::CONTEXT_KEY] ?? null)) {
            throw new \LogicException(sprintf(
                'La transition « %s » ne peut être appliquée que par %s (verrou du stock et envoi de l\'email après commit).',
                $event->getTransition()?->getName() ?? '?',
                PaymentProcessor::class,
            ));
        }
    }
}
