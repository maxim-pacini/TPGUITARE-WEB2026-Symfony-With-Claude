<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Entity\Order;
use App\Entity\User;
use App\Service\OrderReferenceGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Crée une commande (sans session : réutilisable par les fixtures et les tests).
 *
 * Tout se passe dans une seule transaction : référence, lignes figées, puis transition
 * `checkout`. Aucune commande au statut « panier » n'est donc visible en base.
 * Le stock n'est ni vérifié ni décrémenté ici (contrôle au paiement, étape 10).
 */
final readonly class OrderCreator
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderReferenceGenerator $referenceGenerator,
        private WorkflowInterface $orderProcessStateMachine,
    ) {
    }

    /**
     * @param list<OrderLine> $lines
     *
     * @throws \InvalidArgumentException si la liste de lignes est vide
     */
    public function create(User $customer, array $lines): Order
    {
        if ([] === $lines) {
            throw new \InvalidArgumentException('Une commande doit contenir au moins une ligne.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($customer, $lines): Order {
            $order = new Order($customer, $this->referenceGenerator->next());
            foreach ($lines as $line) {
                $order->addItem($line->product, $line->quantity);
            }
            $this->entityManager->persist($order);
            $this->orderProcessStateMachine->apply($order, 'checkout');

            return $order;
        });
    }
}
