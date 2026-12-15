<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Exception\CartChangedException;
use App\Exception\CheckoutInProgressException;
use App\Exception\EmptyCartException;
use App\Exception\PaymentRefusedException;
use App\Payment\PaymentProcessor;
use App\Repository\OrderRepository;
use App\Security\Voter\OrderVoter;
use App\Service\Order\CheckoutService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class OrderController extends AbstractController
{
    #[Route('/commande', name: 'app_order_create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function create(Request $request, CheckoutService $checkout, #[CurrentUser] User $user): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('order_create', $request->request->getString('_token'))) {
            $this->addFlash('error', 'Votre session a expiré. Veuillez réessayer.');

            return $this->redirectToRoute('app_cart', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $order = $checkout->placeOrder($user);
        } catch (EmptyCartException) {
            $this->addFlash('error', 'Votre panier est vide.');

            return $this->redirectToRoute('app_cart', [], Response::HTTP_SEE_OTHER);
        } catch (CartChangedException $e) {
            $this->addFlash('error', \sprintf(
                'Votre panier a changé : stock insuffisant ou article indisponible (%s). Vérifiez-le avant de commander.',
                implode(', ', $e->getProductNames()),
            ));

            return $this->redirectToRoute('app_cart', [], Response::HTTP_SEE_OTHER);
        } catch (CheckoutInProgressException) {
            $this->addFlash('error', 'Une commande est déjà en cours de création. Patientez quelques instants.');

            return $this->redirectToRoute('app_cart', [], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/mes-commandes', name: 'app_order_index', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(OrderRepository $orders, #[CurrentUser] User $user): Response
    {
        return $this->render('order/index.html.twig', ['orders' => $orders->findByCustomer($user)]);
    }

    #[Route('/commande/{id}', name: 'app_order_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: 404)]
    public function show(#[MapEntity] Order $order): Response
    {
        return $this->render('order/show.html.twig', ['order' => $order]);
    }

    #[Route('/commande/{id}/annuler', name: 'app_order_cancel', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(OrderVoter::CANCEL, subject: 'order', statusCode: 404)]
    public function cancel(#[MapEntity] Order $order, Request $request, PaymentProcessor $processor): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('order_cancel_'.$order->getId()->toRfc4122(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'Votre session a expiré. Veuillez réessayer.');
        } else {
            try {
                // Annulation sous verrou : refusée si un paiement a abouti entre-temps (autre session).
                $processor->abandon($order);
                $this->addFlash('success', \sprintf('La commande %s a été annulée.', $order->getReference()));
            } catch (PaymentRefusedException) {
                $this->addFlash('error', 'Cette commande ne peut plus être annulée.');
            }
        }

        return $this->redirectToRoute('app_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * Cible du bouton « Se connecter pour commander » : le pare-feu mémorise cette URL puis y revient
     * après la connexion, qui redirige ensuite vers le panier.
     */
    #[Route('/panier/connexion', name: 'app_cart_login', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function cartLogin(): RedirectResponse
    {
        return $this->redirectToRoute('app_cart');
    }
}
