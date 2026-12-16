<?php

declare(strict_types=1);

namespace App\Service\Cart;

use App\Entity\Product;

/**
 * Ligne de panier résolue : produit chargé, quantité et sous-total en centimes.
 */
final readonly class CartLine
{
    public function __construct(
        public Product $product,
        public int $quantity,
    ) {
    }

    public function getSubtotalInCents(): int
    {
        return $this->product->getPriceInCents() * $this->quantity;
    }
}
