<?php

declare(strict_types=1);

namespace App\Service\Catalog;

use App\Entity\Category;
use App\Repository\ProductRepository;

/**
 * Catalogue public : produits paginés, éventuellement filtrés par catégorie.
 */
final readonly class ProductCatalog
{
    public const int PER_PAGE = 12;

    public function __construct(private ProductRepository $productRepository)
    {
    }

    /**
     * Retourne null si la page demandée dépasse la dernière page (le contrôleur répond alors 404).
     */
    public function getPage(int $page, ?Category $category = null): ?ProductPage
    {
        $paginator = $this->productRepository->paginateCatalog($page, self::PER_PAGE, $category);
        $total = \count($paginator);
        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));

        if ($page > $totalPages) {
            return null;
        }

        return new ProductPage(array_values(iterator_to_array($paginator)), $page, $totalPages, $total);
    }
}
