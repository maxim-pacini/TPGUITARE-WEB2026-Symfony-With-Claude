<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Aucune passerelle de paiement n'est disponible (ex. : passerelle factice désactivée en production).
 */
final class PaymentUnavailableException extends \RuntimeException
{
}
