<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsqu'un ajustement manuel de stock est invalide (delta nul ou démesuré, stock négatif ou trop élevé).
 * Le message est destiné à l'administrateur.
 */
final class StockAdjustmentException extends \DomainException
{
}
