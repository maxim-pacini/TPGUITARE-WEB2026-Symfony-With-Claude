<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsqu'on tente de commander avec un panier vide.
 */
final class EmptyCartException extends \DomainException
{
}
