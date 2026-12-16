<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Attribue des références de commande lisibles (CMD-AAAA-NNNNNN), numérotation annuelle.
 * À appeler dans la transaction de création de la commande.
 */
final readonly class OrderReferenceGenerator
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
    ) {
    }

    public function next(): string
    {
        if (!$this->connection->isTransactionActive()) {
            throw new \LogicException('La référence de commande doit être attribuée dans une transaction.');
        }

        $year = (int) $this->clock->now()->format('Y');

        $this->connection->executeStatement(
            'INSERT INTO order_reference_counter (year, last_value) VALUES (:year, LAST_INSERT_ID(1)) '
            .'ON DUPLICATE KEY UPDATE last_value = LAST_INSERT_ID(last_value + 1)',
            ['year' => $year],
        );

        $number = (int) $this->connection->fetchOne('SELECT LAST_INSERT_ID()');

        return \sprintf('CMD-%d-%06d', $year, $number);
    }
}
