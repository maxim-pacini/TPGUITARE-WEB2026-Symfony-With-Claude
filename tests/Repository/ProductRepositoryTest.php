<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function repo(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    public function testFindByUuidsListeVideRetourneTableauVide(): void
    {
        self::assertSame([], $this->repo()->findByUuids([]));
    }

    public function testFindByUuidsIndexeParUuidEtIgnoreLesInconnus(): void
    {
        $a = ProductFactory::createOne();
        $b = ProductFactory::createOne();
        ProductFactory::createOne();
        $inconnu = (string) new UuidV7();

        $resultat = $this->repo()->findByUuids([$a->getId()->toRfc4122(), $b->getId()->toRfc4122(), $inconnu]);

        self::assertEqualsCanonicalizing([$a->getId()->toRfc4122(), $b->getId()->toRfc4122()], array_keys($resultat));
        self::assertArrayNotHasKey($inconnu, $resultat, 'Un UUID inconnu ne doit pas apparaître.');
        self::assertSame($a->getName(), $resultat[$a->getId()->toRfc4122()]->getName());
    }

    // --- Stock faible (tableau de bord) ---------------------------------------------------------

    public function testCountLowStockEstInclusifSurLeSeuil(): void
    {
        ProductFactory::createOne(['stock' => 0]);
        ProductFactory::createOne(['stock' => 2]);
        ProductFactory::createOne(['stock' => 3]);
        ProductFactory::createOne(['stock' => 10]);

        self::assertSame(2, $this->repo()->countLowStock(2), 'Le seuil est inclusif : stock 0 et 2 comptent, pas 3.');
        self::assertSame(1, $this->repo()->countLowStock(0));
        self::assertSame(4, $this->repo()->countLowStock(10));
    }

    public function testCountLowStockSansProduitRenvoieZeroEntier(): void
    {
        self::assertSame(0, $this->repo()->countLowStock(2));
    }

    public function testFindLowStockTriParStockPuisParNom(): void
    {
        ProductFactory::createOne(['stock' => 2, 'name' => 'Beta']);
        ProductFactory::createOne(['stock' => 0, 'name' => 'Zeta']);
        ProductFactory::createOne(['stock' => 2, 'name' => 'Alpha']);
        ProductFactory::createOne(['stock' => 1, 'name' => 'Mi']);
        ProductFactory::createOne(['stock' => 5, 'name' => 'Hors seuil']);

        $noms = array_map(static fn ($p): string => $p->getName(), $this->repo()->findLowStock(2, 10));

        self::assertSame(['Zeta', 'Mi', 'Alpha', 'Beta'], $noms, 'Tri par stock croissant, puis par nom.');
    }

    public function testFindLowStockRespecteLaLimite(): void
    {
        foreach (['A', 'B', 'C', 'D'] as $nom) {
            ProductFactory::createOne(['stock' => 1, 'name' => $nom]);
        }

        $noms = array_map(static fn ($p): string => $p->getName(), $this->repo()->findLowStock(2, 3));

        self::assertSame(['A', 'B', 'C'], $noms, 'La liste doit être tronquée à la limite demandée.');
    }

    public function testFindLowStockSansProduitConcerneRenvoieListeVide(): void
    {
        ProductFactory::createOne(['stock' => 9]);

        self::assertSame([], $this->repo()->findLowStock(2, 10));
    }
}
