<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

/**
 * Passerelle de paiement : seule frontière entre la boutique et le prestataire.
 *
 * Les contrôleurs ne dépendent que de cette interface. L'implémentation par défaut est factice
 * ({@see FakePaymentGateway}) ; une implémentation Stripe (mode test) créerait une session de paiement
 * ici, et son webhook (composant Webhook) appellerait {@see PaymentProcessor} à la réception du résultat.
 */
interface PaymentGatewayInterface
{
    /**
     * Prépare le paiement de la commande et renvoie l'URL vers laquelle rediriger le client.
     */
    public function startPayment(Order $order): string;
}
