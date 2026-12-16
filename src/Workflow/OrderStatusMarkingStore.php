<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\Order;
use App\Enum\OrderStatus;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;

/**
 * Marking store du workflow `order_process` : lit et écrit `Order::$status` sans setter public.
 *
 * C'est le seul endroit du code autorisé à écrire le statut d'une commande.
 */
final class OrderStatusMarkingStore implements MarkingStoreInterface
{
    public function getMarking(object $subject): Marking
    {
        $order = $this->assertOrder($subject);

        return new Marking([$order->getStatus()->value => 1]);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function setMarking(object $subject, Marking $marking, array $context = []): void
    {
        $order = $this->assertOrder($subject);

        $places = array_keys($marking->getPlaces());
        if (1 !== \count($places)) {
            throw new \InvalidArgumentException(\sprintf('Une commande doit avoir exactement un statut, %d reçu(s).', \count($places)));
        }

        $status = OrderStatus::from((string) $places[0]);

        \Closure::bind(
            static function (Order $order, OrderStatus $status): void {
                $order->status = $status;
            },
            null,
            Order::class,
        )($order, $status);
    }

    private function assertOrder(object $subject): Order
    {
        if (!$subject instanceof Order) {
            throw new \InvalidArgumentException(\sprintf('Le sujet doit être une instance de "%s", "%s" reçu.', Order::class, $subject::class));
        }

        return $subject;
    }
}
