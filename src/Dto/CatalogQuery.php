<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de la query string du catalogue (?page=N).
 */
final readonly class CatalogQuery
{
    public function __construct(
        #[Assert\Positive(message: 'Le numéro de page doit être supérieur ou égal à 1.')]
        public int $page = 1,
    ) {
    }
}
