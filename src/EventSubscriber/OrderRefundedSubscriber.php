<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Enum\OrderStatus;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Après la transition `refund` : remise en stock automatique si, et seulement si, la commande
 * n'avait pas été expédiée (origine `paid`, ADR 0003 décision 11). Depuis `shipped`, le stock
 * s'ajuste à la main dans le back-office.
 *
 * Le verrou pessimiste est pris par {@see \App\Payment\PaymentProcessor::refund()}, qui encadre la transition.
 */
final class OrderRefundedSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.completed.refund' => 'onRefunded'];
    }

    public function onRefunded(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        // Dans un state_machine, chaque transition n'a qu'une origine.
        if (OrderStatus::Paid->value !== $event->getTransition()?->getFroms()[0]) {
            return;
        }

        foreach ($order->getItems() as $item) {
            // Produit supprimé depuis la commande : rien à remettre en stock.
            $item->getProduct()?->increaseStock($item->getQuantity());
        }
    }
}
