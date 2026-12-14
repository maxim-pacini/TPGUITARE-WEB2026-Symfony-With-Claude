<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsqu'on tente de retirer plus d'unités que le stock disponible.
 */
final class InsufficientStockException extends \DomainException
{
}
