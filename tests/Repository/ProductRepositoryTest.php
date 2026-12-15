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
}
