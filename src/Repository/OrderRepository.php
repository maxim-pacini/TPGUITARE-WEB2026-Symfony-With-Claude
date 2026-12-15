<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * Commandes d'un client, de la plus récente à la plus ancienne.
     *
     * @return list<Order>
     */
    public function findByCustomer(User $customer): array
    {
        /** @var list<Order> $orders */
        $orders = $this->createQueryBuilder('o')
            ->where('o.customer = :customer')
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->getQuery()
            ->getResult();

        return $orders;
    }

    /**
     * Nombre de commandes dans un statut donné (tableau de bord).
     */
    public function countByStatus(OrderStatus $status): int
    {
        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.status = :status')
            ->setParameter('status', $status)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Somme des totaux (en centimes) des commandes dans les statuts donnés ; 0 s'il n'y en a aucune.
     *
     * @param list<OrderStatus> $statuses
     */
    public function sumTotalInCentsByStatuses(array $statuses): int
    {
        if ([] === $statuses) {
            return 0;
        }

        // SUM d'entiers : valeur décimale exacte côté SQL, convertie en int (aucun float).
        return (int) $this->createQueryBuilder('o')
            ->select('COALESCE(SUM(o.totalInCents), 0)')
            ->where('o.status IN (:statuses)')
            ->setParameter('statuses', $statuses)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
