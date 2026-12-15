<?php

declare(strict_types=1);

namespace App\Tests\Service\Catalog;

use App\Entity\Product;
use App\Exception\StockAdjustmentException;
use App\Factory\ProductFactory;
use App\Service\Catalog\StockAdjuster;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class StockAdjusterTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function ajusteur(): StockAdjuster
    {
        return self::getContainer()->get(StockAdjuster::class);
    }

    public function testAjoutEtRetraitSontPersistes(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);

        $resultat = $this->ajusteur()->adjust($produit, 5);
        self::assertSame(10, $resultat->before);
        self::assertSame(15, $resultat->after);
        self::assertSame(15, $this->stockEnBase($produit));

        $this->ajusteur()->adjust($produit, -15);
        self::assertSame(0, $this->stockEnBase($produit), 'Ramener le stock à zéro est permis.');
    }

    public function testUnStockQuiDeviendraitNegatifEstRefuseEtInchange(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);

        try {
            $this->ajusteur()->adjust($produit, -4);
            self::fail('Une StockAdjustmentException était attendue.');
        } catch (StockAdjustmentException $e) {
            self::assertStringContainsString('négatif', $e->getMessage());
        }
        self::assertSame(3, $this->stockEnBase($produit));
    }

    public function testLeStockMaximalNePeutPasEtreDepasse(): void
    {
        $produit = ProductFactory::createOne(['stock' => Product::MAX_STOCK - 1]);

        $this->expectException(StockAdjustmentException::class);
        try {
            $this->ajusteur()->adjust($produit, 2);
        } finally {
            self::assertSame(Product::MAX_STOCK - 1, $this->stockEnBase($produit));
        }
    }

    /** @return iterable<string, array{int}> */
    public static function deltasInvalides(): iterable
    {
        yield 'zéro' => [0];
        yield 'démesuré positif' => [Product::MAX_STOCK + 1];
        yield 'démesuré négatif' => [-\PHP_INT_MAX];
    }

    #[DataProvider('deltasInvalides')]
    public function testUnDeltaInvalideEstRefuse(int $delta): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);

        $this->expectException(StockAdjustmentException::class);
        $this->ajusteur()->adjust($produit, $delta);
    }

    public function testLeVerrouRelitLeStockRealEnBaseAvantDAppliquerLeDelta(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $entite = $this->em()->find(Product::class, $produit->getId());
        self::assertSame(10, $entite?->getStock());

        // Un paiement concurrent décrémente le stock en base pendant que l'entité en mémoire est périmée.
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock = 4 WHERE id = ?', [$produit->getId()->toBinary()]);

        $resultat = $this->ajusteur()->adjust($entite, 3);

        self::assertSame(4, $resultat->before, 'Le stock doit être relu (refresh) et non pris dans l\'entité périmée.');
        self::assertSame(7, $this->stockEnBase($produit), '4 + 3, pas 10 + 3 : le paiement concurrent n\'est pas écrasé.');
    }
}
