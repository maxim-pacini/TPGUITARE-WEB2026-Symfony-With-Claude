<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Payment\OrderConfirmationMailer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Après la transition `pay` : décrémente le stock et déclenche l'email de confirmation.
 *
 * Dans le parcours HTTP, {@see \App\Payment\PaymentProcessor} ouvre la transaction, verrouille et relit les
 * produits (`PESSIMISTIC_WRITE`) avant `apply('pay')` ; cet abonné s'exécute donc sous ce verrou et le flush
 * du processeur écrit statut et stocks dans la même transaction. L'email est mis en file puis envoyé après le
 * commit (par le processeur, sinon en fin de requête ou de commande : fixtures).
 */
final readonly class OrderPaidSubscriber implements EventSubscriberInterface
{
    public function __construct(private OrderConfirmationMailer $confirmationMailer)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.completed.pay' => 'onPaid'];
    }

    public function onPaid(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        foreach ($order->getItems() as $item) {
            // Garde-fou : la ligne dont le produit a disparu est refusée en amont par PaymentProcessor.
            // decreaseStock() lève InsufficientStockException plutôt que de passer sous zéro.
            $item->getProduct()?->decreaseStock($item->getQuantity());
        }

        $this->confirmationMailer->schedule($order);
    }
}
