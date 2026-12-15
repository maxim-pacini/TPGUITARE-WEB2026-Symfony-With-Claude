<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Entity\Order;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Annulation d'une commande en attente de paiement (transition `cancel`).
 */
final readonly class OrderCancellation
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkflowInterface $orderProcessStateMachine,
    ) {
    }

    /**
     * @throws \Symfony\Component\Workflow\Exception\LogicException si l'annulation n'est plus possible
     */
    public function cancel(Order $order): void
    {
        $this->orderProcessStateMachine->apply($order, 'cancel');
        $this->entityManager->flush();
    }
}
