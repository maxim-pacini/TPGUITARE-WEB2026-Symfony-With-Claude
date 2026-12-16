<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Entity\Order;
use App\Entity\User;
use App\Exception\CartChangedException;
use App\Exception\CheckoutInProgressException;
use App\Exception\EmptyCartException;
use App\Repository\ProductRepository;
use App\Service\Cart\CartService;
use Symfony\Component\Lock\LockFactory;

/**
 * Transforme le panier de session en commande (statut `pending_payment`).
 *
 * Le stock est contrôlé sur les quantités brutes du panier, avant la transaction ; il n'est
 * ni réservé ni décrémenté (le contrôle qui fait foi a lieu au paiement). Le panier n'est
 * vidé qu'après le commit de la commande.
 */
final readonly class CheckoutService
{
    private const int LOCK_TTL_SECONDS = 30;

    public function __construct(
        private CartService $cart,
        private ProductRepository $productRepository,
        private OrderCreator $orderCreator,
        private LockFactory $lockFactory,
    ) {
    }

    /**
     * @throws CheckoutInProgressException si une commande est déjà en cours de création pour cet utilisateur
     * @throws EmptyCartException          si le panier est vide
     * @throws CartChangedException        si un produit a disparu, est épuisé ou n'a plus un stock suffisant
     */
    public function placeOrder(User $customer): Order
    {
        $lock = $this->lockFactory->createLock('order-checkout-'.$customer->getId()->toRfc4122(), self::LOCK_TTL_SECONDS);
        if (!$lock->acquire(false)) {
            throw new CheckoutInProgressException('Une commande est déjà en cours de création.');
        }

        try {
            $raw = $this->cart->getRawItems();
            if ([] === $raw) {
                throw new EmptyCartException('Le panier est vide.');
            }

            $products = $this->productRepository->findByUuids(array_keys($raw));

            $lines = [];
            $problems = [];
            foreach ($raw as $uuid => $quantity) {
                $product = $products[$uuid] ?? null;
                if (null === $product) {
                    $problems[] = 'un article qui n\'est plus au catalogue';

                    continue;
                }
                if ($product->getStock() < 1 || $quantity > $product->getStock()) {
                    $problems[] = $product->getName();

                    continue;
                }
                $lines[] = new OrderLine($product, $quantity);
            }
            if ([] !== $problems) {
                throw new CartChangedException($problems);
            }

            $order = $this->orderCreator->create($customer, $lines);
            $this->cart->clear();

            return $order;
        } finally {
            $lock->release();
        }
    }
}
