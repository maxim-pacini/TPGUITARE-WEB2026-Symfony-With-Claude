<?php

declare(strict_types=1);

namespace App\Exception;

final class TooManyRegistrationsException extends \RuntimeException
{
    public function __construct(public readonly ?\DateTimeImmutable $retryAfter = null)
    {
        parent::__construct("Trop d'inscriptions depuis votre adresse. Réessayez plus tard.");
    }
}
