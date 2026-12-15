<?php

declare(strict_types=1);

namespace App\Exception;

final class EmailAlreadyUsedException extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Un compte existe déjà avec cet email.', 0, $previous);
    }
}
