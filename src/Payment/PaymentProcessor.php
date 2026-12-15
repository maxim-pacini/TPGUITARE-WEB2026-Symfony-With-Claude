<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Exception\PaymentRefusedException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applique le résultat d'un paiement à la commande : point d'entrée commun du contrôleur factice
 * et, plus tard, d'un webhook Stripe.
 *
 * Chaque opération se fait dans une transaction qui verrouille d'abord la commande (statut relu, donc
 * deux requêtes simultanées se sérialisent) puis les produits (`PESSIMISTIC_WRITE`) : contrôle du stock,
 * transition et décrémentation sont atomiques. Une garde de workflow ne convenait pas : elle s'exécute
 * hors transaction (et à chaque `workflow_can()` d'un template), sans pouvoir tenir un verrou jusqu'à
 * la décrémentation, et ne produit pas de message détaillé par produit.
 */
final readonly class PaymentProcessor
{
    /** Clé de contexte de workflow : seule la présence de ce drapeau autorise `pay` et `refund` (M2). */
    public const string CONTEXT_KEY = 'via_payment_processor';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkflowInterface $orderProcessStateMachine,
        private ProductStockLocker $stockLocker,
        private OrderConfirmationMailer $confirmationMailer,
    ) {
    }

    /**
     * Paiement accepté : transition `pay`, décrémentation du stock et email (par l'abonné `completed.pay`).
     *
     * @throws PaymentRefusedException commande non payable, produit supprimé ou stock insuffisant (rien n'est modifié)
     */
    public function pay(Order $order): void
    {
        try {
            $reasons = $this->entityManager->wrapInTransaction(fn (): array => $this->payLocked($order));
        } catch (\Throwable $e) {
            // Rollback : aucun email ne doit partir pour un paiement qui n'a pas eu lieu.
            $this->confirmationMailer->discardScheduled();

            throw $e;
        }

        if ([] !== $reasons) {
            throw new PaymentRefusedException($reasons);
        }

        // Après le commit : le paiement est acquis, un échec d'envoi n'a aucune incidence. Si l'appelant
        // a ouvert une transaction englobante (fixtures), le commit réel n'a pas encore eu lieu : l'envoi
        // est alors reporté à la fin de la commande console (OrderConfirmationMailer).
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            $this->confirmationMailer->sendScheduled();
        }
    }

    /**
     * Corps de la transaction de paiement.
     *
     * @return list<string> motifs de refus (liste vide si le paiement a été appliqué)
     */
    private function payLocked(Order $order): array
    {
        $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
        if (!$this->orderProcessStateMachine->can($order, 'pay')) {
            return ['La commande n\'est plus en attente de paiement.'];
        }

        $missing = $this->stockLocker->lock($order);
        $reasons = [];
        foreach ($order->getItems() as $index => $item) {
            $product = $item->getProduct();
            if (null === $product || isset($missing[$index])) {
                $reasons[] = \sprintf('« %s » n\'est plus au catalogue.', $item->getProductName());
            } elseif ($product->getStock() < $item->getQuantity()) {
                $reasons[] = \sprintf(
                    'Stock insuffisant pour « %s » (%d demandé(s), %d disponible(s)).',
                    $item->getProductName(),
                    $item->getQuantity(),
                    $product->getStock(),
                );
            }
        }
        if ([] !== $reasons) {
            // Pas d'exception ici : elle fermerait l'EntityManager. Le commit ne contient aucune écriture.
            return $reasons;
        }

        // L'abonné `completed.pay` décrémente le stock ; le flush de wrapInTransaction l'écrit avec le statut.
        $this->orderProcessStateMachine->apply($order, 'pay', [self::CONTEXT_KEY => true]);

        return [];
    }

    /**
     * Abandon du paiement : transition `cancel` (le stock n'a jamais été touché).
     *
     * @throws PaymentRefusedException si la commande n'est plus annulable
     */
    public function abandon(Order $order): void
    {
        $this->applyLocked($order, 'cancel', false, 'La commande n\'est plus en attente de paiement.');
    }

    /**
     * Remboursement (back-office) : transition `refund` ; l'abonné remet le stock en place seulement
     * depuis `paid`, d'où le verrou des produits dans ce cas.
     *
     * @throws PaymentRefusedException si la commande n'est pas remboursable
     */
    public function refund(Order $order): void
    {
        $this->applyLocked($order, 'refund', true, 'Cette commande ne peut pas être remboursée.');
    }

    private function applyLocked(Order $order, string $transition, bool $lockProducts, string $refusal): void
    {
        $applied = $this->entityManager->wrapInTransaction(function () use ($order, $transition, $lockProducts): bool {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if (!$this->orderProcessStateMachine->can($order, $transition)) {
                return false;
            }
            if ($lockProducts) {
                $this->stockLocker->lock($order);
            }
            $this->orderProcessStateMachine->apply($order, $transition, [self::CONTEXT_KEY => true]);

            return true;
        });

        if (!$applied) {
            throw new PaymentRefusedException([$refusal]);
        }
    }
}
