<?php

declare(strict_types=1);

namespace App\Tests\Service\Catalog;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Service\Catalog\ProductCatalog;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductCatalogTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private ProductCatalog $catalog;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->catalog = self::getContainer()->get(ProductCatalog::class);
    }

    public function testVingtCinqProduitsDonnentTroisPages(): void
    {
        ProductFactory::createMany(25);

        $page = $this->catalog->getPage(1);

        self::assertNotNull($page);
        self::assertSame(3, $page->totalPages, 'Il devrait y avoir 3 pages pour 25 produits.');
        self::assertSame(25, $page->totalItems);
        self::assertCount(12, $page->products);
        self::assertFalse($page->hasPrevious());
        self::assertTrue($page->hasNext());
        $derniere = $this->catalog->getPage(3);
        self::assertNotNull($derniere);
        self::assertCount(1, $derniere->products, 'La dernière page ne contient qu\'un produit.');
    }

    public function testPageAuDelaDeLaDerniereRetourneNull(): void
    {
        ProductFactory::createMany(25);

        self::assertNull($this->catalog->getPage(4), 'Une page hors bornes doit retourner null.');
    }

    public function testCatalogueVideRetournePageUnVide(): void
    {
        $page = $this->catalog->getPage(1);

        self::assertNotNull($page, 'La page 1 d\'un catalogue vide doit exister.');
        self::assertSame([], $page->products);
        self::assertSame(1, $page->totalPages);
        self::assertSame(0, $page->totalItems);
        self::assertNull($this->catalog->getPage(2));
    }

    public function testFiltreParCategorie(): void
    {
        $electriques = CategoryFactory::createOne();
        $acoustiques = CategoryFactory::createOne();
        ProductFactory::createMany(14, ['category' => $electriques]);
        ProductFactory::createMany(3, ['category' => $acoustiques]);

        $page = $this->catalog->getPage(1, $acoustiques);

        self::assertNotNull($page);
        self::assertSame(3, $page->totalItems);
        self::assertSame(1, $page->totalPages);
        foreach ($page->products as $produit) {
            self::assertSame($acoustiques->getId(), $produit->getCategory()->getId());
        }

        self::assertSame(2, $this->catalog->getPage(1, $electriques)?->totalPages);
    }

    public function testTriStableSansDoublonEntrePages(): void
    {
        ProductFactory::createMany(25);

        $ids = [];
        foreach ([1, 2, 3] as $numero) {
            $page = $this->catalog->getPage($numero);
            self::assertNotNull($page);
            foreach ($page->products as $produit) {
                $ids[] = $produit->getId()->toRfc4122();
            }
        }

        self::assertCount(25, $ids);
        self::assertCount(25, array_unique($ids), 'Aucun produit ne doit apparaître sur deux pages.');
    }
}
