<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsqu'une commande ne peut pas être marquée comme expédiée (statut autre que « payée »).
 * Aucune transition n'a eu lieu.
 */
final class OrderNotShippableException extends \DomainException
{
}
