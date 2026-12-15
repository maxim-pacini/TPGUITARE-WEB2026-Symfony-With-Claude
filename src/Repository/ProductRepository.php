<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits du catalogue, plus récents d'abord ; tri stable (createdAt puis id).
     * La catégorie est chargée en jointure (pas de N+1).
     *
     * @return Paginator<Product>
     */
    public function paginateCatalog(int $page, int $perPage, ?Category $category = null): Paginator
    {
        $qb = $this->createQueryBuilder('p')
            ->addSelect('c')
            ->innerJoin('p.category', 'c')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'ASC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if (null !== $category) {
            $qb->andWhere('p.category = :category')->setParameter('category', $category);
        }

        // fetchJoinCollection false : jointure ManyToOne, pas de collection à dédoublonner.
        return new Paginator($qb, false);
    }

    /**
     * Charge d'un coup les produits correspondant aux UUID donnés (panier).
     * Les UUID inconnus sont simplement absents du résultat.
     *
     * @param list<string> $uuids UUID au format RFC 4122, déjà validés
     *
     * @return array<string, Product> produits indexés par UUID (chaîne)
     */
    public function findByUuids(array $uuids): array
    {
        if ([] === $uuids) {
            return [];
        }

        // Un paramètre typé « uuid » par identifiant : indépendant du stockage natif ou binaire.
        $qb = $this->createQueryBuilder('p');
        $placeholders = [];
        foreach (array_values($uuids) as $i => $uuid) {
            $placeholders[] = ':id'.$i;
            $qb->setParameter('id'.$i, Uuid::fromString($uuid), UuidType::NAME);
        }

        /** @var list<Product> $products */
        $products = $qb->where('p.id IN ('.implode(', ', $placeholders).')')->getQuery()->getResult();

        $indexed = [];
        foreach ($products as $product) {
            $indexed[$product->getId()->toRfc4122()] = $product;
        }

        return $indexed;
    }

    /**
     * Nombre de produits épuisés ou en stock faible (stock inférieur ou égal au seuil).
     */
    public function countLowStock(int $threshold): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.stock <= :threshold')
            ->setParameter('threshold', $threshold)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Produits épuisés ou en stock faible, les plus bas d'abord.
     *
     * @return list<Product>
     */
    public function findLowStock(int $threshold, int $limit): array
    {
        /** @var list<Product> $products */
        $products = $this->createQueryBuilder('p')
            ->where('p.stock <= :threshold')
            ->setParameter('threshold', $threshold)
            ->orderBy('p.stock', 'ASC')
            ->addOrderBy('p.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $products;
    }
}
