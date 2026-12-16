<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Entity\OrderItem;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;

/**
 * Verrouille (`SELECT ... FOR UPDATE`) et relit les produits d'une commande.
 * À appeler uniquement dans une transaction : le verrou tient jusqu'au commit ou au rollback.
 */
final readonly class ProductStockLocker
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Les produits sont verrouillés dans l'ordre croissant de leur identifiant, pour éviter les
     * interblocages entre deux paiements concernant les mêmes produits.
     *
     * @return array<int, OrderItem> lignes dont le produit a disparu (supprimé ou déjà `null`), indexées par position
     */
    public function lock(Order $order): array
    {
        $missing = [];
        $locked = [];
        foreach ($order->getItems() as $index => $item) {
            $product = $item->getProduct();
            if (null === $product) {
                $missing[$index] = $item;
                continue;
            }
            $locked[$product->getId()->toRfc4122()] = [$product, $index, $item];
        }
        ksort($locked);

        foreach ($locked as [$product, $index, $item]) {
            try {
                $this->entityManager->refresh($product, LockMode::PESSIMISTIC_WRITE);
            } catch (EntityNotFoundException) {
                $missing[$index] = $item;
            }
        }
        ksort($missing);

        return $missing;
    }
}
