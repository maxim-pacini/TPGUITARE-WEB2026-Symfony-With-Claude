<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Compteur technique des références de commande, incrémenté uniquement
 * par {@see \App\Service\OrderReferenceGenerator} en SQL natif.
 */
#[ORM\Entity]
#[ORM\Table(name: 'order_reference_counter')]
class OrderReferenceCounter
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
        private readonly int $year,
        #[ORM\Column(options: ['unsigned' => true])]
        private readonly int $lastValue,
    ) {
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getLastValue(): int
    {
        return $this->lastValue;
    }
}
