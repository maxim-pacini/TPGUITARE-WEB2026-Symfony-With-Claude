<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Exception\PaymentRefusedException;
use App\Payment\PaymentProcessor;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Fausse passerelle bancaire (sandbox) : trois boutons pour simuler succès, échec ou abandon.
 */
#[Route('/paiement-factice/{id}', requirements: ['id' => Requirement::UUID])]
#[IsGranted(OrderVoter::PAY, subject: 'order', statusCode: 404)]
final class FakePaymentController extends AbstractController
{
    /**
     * La passerelle factice n'existe pas hors sandbox : désactivée (`FAKE_PAYMENT_ENABLED=0`, cas de la
     * production), toutes ses routes répondent 404. Le contrôle est dans le constructeur, donc commun
     * à chaque action, y compris celles qu'on ajouterait plus tard.
     */
    public function __construct(#[Autowire('%app.fake_payment_enabled%')] bool $enabled)
    {
        if (!$enabled) {
            throw new NotFoundHttpException('Passerelle de paiement factice désactivée.');
        }
    }

    #[Route('', name: 'app_fake_payment', methods: ['GET'])]
    public function show(#[MapEntity] Order $order): Response
    {
        return $this->render('payment/fake.html.twig', ['order' => $order]);
    }

    #[Route('/succes', name: 'app_fake_payment_success', methods: ['POST'])]
    public function success(#[MapEntity] Order $order, Request $request, PaymentProcessor $processor): RedirectResponse
    {
        if (!$this->isTokenValid($order, $request)) {
            return $this->expired($order);
        }

        try {
            $processor->pay($order);
        } catch (PaymentRefusedException $e) {
            $this->addFlash('error', 'Paiement refusé, aucun débit effectué. '.implode(' ', $e->getReasons()));

            return $this->backToOrder($order);
        }

        $this->addFlash('success', \sprintf('Paiement accepté : la commande %s est payée. Un email de confirmation vous sera envoyé.', $order->getReference()));

        return $this->backToOrder($order);
    }

    #[Route('/echec', name: 'app_fake_payment_failure', methods: ['POST'])]
    public function failure(#[MapEntity] Order $order, Request $request): RedirectResponse
    {
        if (!$this->isTokenValid($order, $request)) {
            return $this->expired($order);
        }

        // Aucune transition : la commande reste en attente et le paiement peut être relancé.
        $this->addFlash('error', 'Paiement refusé : fonds insuffisants. Votre commande reste en attente, vous pouvez réessayer.');

        return $this->backToOrder($order);
    }

    #[Route('/abandon', name: 'app_fake_payment_abandon', methods: ['POST'])]
    public function abandon(#[MapEntity] Order $order, Request $request, PaymentProcessor $processor): RedirectResponse
    {
        if (!$this->isTokenValid($order, $request)) {
            return $this->expired($order);
        }

        try {
            $processor->abandon($order);
            $this->addFlash('success', \sprintf('Paiement abandonné : la commande %s a été annulée.', $order->getReference()));
        } catch (PaymentRefusedException $e) {
            $this->addFlash('error', implode(' ', $e->getReasons()));
        }

        return $this->backToOrder($order);
    }

    private function isTokenValid(Order $order, Request $request): bool
    {
        return $this->isCsrfTokenValid('fake_payment_'.$order->getId()->toRfc4122(), $request->request->getString('_token'));
    }

    private function expired(Order $order): RedirectResponse
    {
        $this->addFlash('error', 'Votre session a expiré. Veuillez réessayer.');

        return $this->backToOrder($order);
    }

    private function backToOrder(Order $order): RedirectResponse
    {
        return $this->redirectToRoute('app_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
    }
}
