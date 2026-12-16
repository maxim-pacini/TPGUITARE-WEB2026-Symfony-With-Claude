<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Exception\PaymentUnavailableException;
use App\Payment\PaymentGatewayInterface;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Point d'entrée du paiement, indépendant de la passerelle (factice ou Stripe).
 */
final class PaymentController extends AbstractController
{
    #[Route('/commande/{id}/payer', name: 'app_order_pay', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::PAY, subject: 'order', statusCode: 404)]
    public function start(#[MapEntity] Order $order, PaymentGatewayInterface $gateway): RedirectResponse
    {
        try {
            return $this->redirect($gateway->startPayment($order), Response::HTTP_SEE_OTHER);
        } catch (PaymentUnavailableException) {
            $this->addFlash('error', 'Le paiement est momentanément indisponible. Votre commande reste en attente.');

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
        }
    }
}
