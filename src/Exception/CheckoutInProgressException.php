<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsqu'une commande est déjà en cours de création pour le même utilisateur (double envoi).
 */
final class CheckoutInProgressException extends \RuntimeException
{
}
