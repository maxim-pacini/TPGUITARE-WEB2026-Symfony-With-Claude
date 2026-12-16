<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Entity\Product;

/**
 * Ligne demandée pour la création d'une commande : produit et quantité (au moins 1).
 */
final readonly class OrderLine
{
    public function __construct(
        public Product $product,
        public int $quantity,
    ) {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité doit être supérieure ou égale à 1.');
        }
    }
}
