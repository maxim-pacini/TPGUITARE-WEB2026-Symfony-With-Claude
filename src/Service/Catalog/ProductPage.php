<?php

declare(strict_types=1);

namespace App\Service\Catalog;

use App\Entity\Product;

/**
 * Page de produits du catalogue (valeur immuable).
 */
final readonly class ProductPage
{
    /**
     * @param list<Product> $products
     */
    public function __construct(
        public array $products,
        public int $page,
        public int $totalPages,
        public int $totalItems,
    ) {
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->totalPages;
    }
}
