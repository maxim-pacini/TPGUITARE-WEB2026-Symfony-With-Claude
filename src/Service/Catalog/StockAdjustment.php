<?php

declare(strict_types=1);

namespace App\Service\Catalog;

/**
 * Résultat d'un ajustement de stock : valeurs avant et après.
 */
final readonly class StockAdjustment
{
    public function __construct(
        public int $before,
        public int $after,
    ) {
    }
}
