<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Entity\Order;
use App\Exception\OrderNotShippableException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Expédition d'une commande (back-office) : transition `ship` du workflow `order_process`.
 *
 * Comme {@see \App\Payment\PaymentProcessor}, la commande est verrouillée (`PESSIMISTIC_WRITE`) et son statut
 * relu dans une transaction : une expédition simultanée à un remboursement se sérialise et la transition
 * est évaluée sur le statut réel.
 */
final readonly class OrderShipper
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkflowInterface $orderProcessStateMachine,
    ) {
    }

    /**
     * @throws OrderNotShippableException si la commande n'est plus « payée »
     */
    public function ship(Order $order): void
    {
        $shipped = $this->entityManager->wrapInTransaction(function () use ($order): bool {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if (!$this->orderProcessStateMachine->can($order, 'ship')) {
                return false;
            }
            $this->orderProcessStateMachine->apply($order, 'ship');

            return true;
        });

        if (!$shipped) {
            throw new OrderNotShippableException('Cette commande ne peut pas être expédiée (elle doit être payée).');
        }
    }
}
