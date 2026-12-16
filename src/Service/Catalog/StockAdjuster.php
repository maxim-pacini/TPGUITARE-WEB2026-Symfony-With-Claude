<?php

declare(strict_types=1);

namespace App\Service\Catalog;

use App\Entity\Product;
use App\Exception\InsufficientStockException;
use App\Exception\StockAdjustmentException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ajustement manuel du stock (back-office) par un delta signé.
 *
 * Le produit est verrouillé (`PESSIMISTIC_WRITE`) et relu dans une transaction : un paiement concurrent
 * (qui décrémente le stock sous le même verrou) ne peut donc pas être écrasé par une valeur périmée.
 */
final readonly class StockAdjuster
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws StockAdjustmentException si le delta est nul ou démesuré, ou si le stock deviendrait négatif ou trop élevé
     */
    public function adjust(Product $product, int $delta): StockAdjustment
    {
        if (0 === $delta || abs($delta) > Product::MAX_STOCK) {
            throw new StockAdjustmentException(\sprintf('Le delta doit être un entier non nul, de 1 à %d en valeur absolue.', Product::MAX_STOCK));
        }

        return $this->entityManager->wrapInTransaction(function () use ($product, $delta): StockAdjustment {
            $this->entityManager->refresh($product, LockMode::PESSIMISTIC_WRITE);
            $before = $product->getStock();

            if ($before + $delta > Product::MAX_STOCK) {
                throw new StockAdjustmentException(\sprintf('Le stock ne peut pas dépasser %d (stock actuel : %d).', Product::MAX_STOCK, $before));
            }

            try {
                $delta > 0 ? $product->increaseStock($delta) : $product->decreaseStock(-$delta);
            } catch (InsufficientStockException) {
                throw new StockAdjustmentException(\sprintf('Le stock deviendrait négatif (stock actuel : %d, ajustement : %d).', $before, $delta));
            }

            $this->entityManager->flush();

            return new StockAdjustment($before, $product->getStock());
        });
    }
}
