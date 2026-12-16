<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Exception\PaymentUnavailableException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Passerelle factice : renvoie vers la page interne qui imite une banque (`FakePaymentController`).
 */
final readonly class FakePaymentGateway implements PaymentGatewayInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire('%app.fake_payment_enabled%')] private bool $enabled,
    ) {
    }

    /**
     * @throws PaymentUnavailableException si la passerelle factice est désactivée (production)
     */
    public function startPayment(Order $order): string
    {
        if (!$this->enabled) {
            throw new PaymentUnavailableException('Passerelle de paiement factice désactivée.');
        }

        return $this->urlGenerator->generate('app_fake_payment', ['id' => $order->getId()]);
    }
}
