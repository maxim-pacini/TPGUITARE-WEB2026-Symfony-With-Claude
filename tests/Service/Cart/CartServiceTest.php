<?php

declare(strict_types=1);

namespace App\Tests\Service\Cart;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use App\Service\Cart\CartService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Session $session;
    private CartService $cart;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);
        $this->cart = new CartService($stack, self::getContainer()->get(ProductRepository::class));
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    private function produit(int $stock = 10, int $prix = 1000): Product
    {
        return ProductFactory::createOne(['stock' => $stock, 'priceInCents' => $prix]);
    }

    private function changerStock(Product $product, int $stock): void
    {
        $product->setStock($stock);
        $this->em->flush();
    }

    public function testPanierVideAuDepart(): void
    {
        self::assertTrue($this->cart->isEmpty(), 'Le panier neuf doit être vide.');
        self::assertSame(0, $this->cart->getItemCount());
        self::assertSame([], $this->cart->getLines());
        self::assertSame(0, $this->cart->getTotalInCents());
    }

    public function testAjoutEtCumulDesQuantites(): void
    {
        $p = $this->produit();

        self::assertSame(2, $this->cart->add($p, 2));
        self::assertSame(5, $this->cart->add($p, 3), 'Les ajouts doivent se cumuler.');
        self::assertSame(5, $this->cart->getQuantity($p));
        self::assertSame(5, $this->cart->getItemCount());
        self::assertFalse($this->cart->isEmpty());
    }

    public function testQuantiteNulleOuNegativeLeveUneException(): void
    {
        $p = $this->produit();

        foreach ([0, -1] as $quantite) {
            try {
                $this->cart->add($p, $quantite);
                self::fail('add() doit refuser la quantité '.$quantite);
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
            try {
                $this->cart->setQuantity($p, $quantite);
                self::fail('setQuantity() doit refuser la quantité '.$quantite);
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertTrue($this->cart->isEmpty());
    }

    public function testAjoutPlafonneAuStockAvecCumul(): void
    {
        $p = $this->produit(5);

        self::assertSame(3, $this->cart->add($p, 3));
        self::assertSame(5, $this->cart->add($p, 4), 'Le cumul doit être plafonné au stock.');
        self::assertSame(5, $this->cart->getQuantity($p));
    }

    public function testSetQuantityPlafonneAuStockEtRemplace(): void
    {
        $p = $this->produit(5);

        self::assertSame(5, $this->cart->setQuantity($p, 50));
        self::assertSame(2, $this->cart->setQuantity($p, 2), 'setQuantity remplace la quantité.');
        self::assertSame(2, $this->cart->getQuantity($p));
    }

    public function testProduitEpuiseRetourneZeroEtAbsentDuPanier(): void
    {
        $p = $this->produit(0);

        self::assertSame(0, $this->cart->add($p, 1));
        self::assertSame(0, $this->cart->setQuantity($p, 1));
        self::assertSame(0, $this->cart->getQuantity($p));
        self::assertTrue($this->cart->isEmpty());
    }

    public function testProduitDevenuEpuiseEstRetireParLAjout(): void
    {
        $p = $this->produit(5);
        $this->cart->add($p, 2);
        $this->changerStock($p, 0);

        self::assertSame(0, $this->cart->add($p, 1));
        self::assertTrue($this->cart->isEmpty(), 'Le produit épuisé doit être retiré du panier.');
    }

    public function testRemoveRemoveByIdEtClear(): void
    {
        $a = $this->produit();
        $b = $this->produit();
        $c = $this->produit();
        $this->cart->add($a, 1);
        $this->cart->add($b, 1);
        $this->cart->add($c, 1);

        $this->cart->remove($a);
        self::assertSame(0, $this->cart->getQuantity($a));
        $this->cart->removeById($b->getId()->toRfc4122());
        self::assertSame(0, $this->cart->getQuantity($b));
        self::assertSame(1, $this->cart->getItemCount());

        $this->cart->clear();
        self::assertTrue($this->cart->isEmpty());
        self::assertFalse($this->session->has('cart'), 'La clé de session doit être supprimée.');
    }

    public function testRetirerUnProduitAbsentNeFaitRien(): void
    {
        $this->cart->add($this->produit(), 1);
        $this->cart->removeById((string) new UuidV7());

        self::assertSame(1, $this->cart->getItemCount());
    }

    public function testLignesDansLOrdreDAjout(): void
    {
        $a = $this->produit();
        $b = $this->produit();
        $c = $this->produit();
        $this->cart->add($b, 1);
        $this->cart->add($c, 1);
        $this->cart->add($a, 1);
        $this->cart->add($b, 1);

        $ids = array_map(static fn ($l) => $l->product->getId()->toRfc4122(), $this->cart->getLines());

        self::assertSame([$b->getId()->toRfc4122(), $c->getId()->toRfc4122(), $a->getId()->toRfc4122()], $ids);
    }

    public function testTotalEnCentimesEstUnEntierExact(): void
    {
        $a = $this->produit(10, 1999);
        $b = $this->produit(10, 1);
        $this->cart->add($a, 3);
        $this->cart->add($b, 7);

        $total = $this->cart->getTotalInCents();

        self::assertIsInt($total);
        self::assertSame(1999 * 3 + 7, $total);
        self::assertSame(5997, $this->cart->getLines()[0]->getSubtotalInCents());
    }

    public function testLigneAvecUuidInvalideOuProduitSupprimeEstNettoyee(): void
    {
        $ok = $this->produit();
        $disparu = $this->produit();
        $this->cart->add($ok, 2);
        $this->cart->add($disparu, 1);
        $this->session->set('cart', $this->session->get('cart') + ['pas-un-uuid' => 3, (string) new UuidV7() => 2]);
        $this->em->remove($disparu);
        $this->em->flush();

        $lignes = $this->cart->getLines();

        self::assertCount(1, $lignes);
        self::assertSame($ok->getId()->toRfc4122(), $lignes[0]->product->getId()->toRfc4122());
        self::assertSame([$ok->getId()->toRfc4122() => 2], $this->session->get('cart'), 'La session doit être nettoyée.');
    }

    public function testQuantiteRameneeAuStockALaLecture(): void
    {
        $p = $this->produit(10);
        $this->cart->add($p, 8);
        $this->changerStock($p, 3);

        $lignes = $this->cart->getLines();

        self::assertSame(3, $lignes[0]->quantity);
        self::assertSame([$p->getId()->toRfc4122() => 3], $this->session->get('cart'));
    }

    public function testLigneRetireeSiLeStockPasseAZero(): void
    {
        $p = $this->produit(10);
        $this->cart->add($p, 2);
        $this->changerStock($p, 0);

        self::assertSame([], $this->cart->getLines());
        self::assertFalse($this->session->has('cart'));
    }

    public function testSessionCorrompueEstIgnoree(): void
    {
        $p = $this->produit();
        $this->session->set('cart', 'n\'importe quoi');
        self::assertTrue($this->cart->isEmpty());

        $this->session->set('cart', [
            $p->getId()->toRfc4122() => '3',
            'abc' => 2,
            0 => 5,
            (string) new UuidV7() => -4,
            (string) new UuidV7() => 1.5,
        ]);

        self::assertTrue($this->cart->isEmpty(), 'Aucune entrée corrompue ne doit être retenue.');
        self::assertSame(0, $this->cart->getItemCount());
        self::assertSame([], $this->cart->getLines());
    }

    public function testCacheInvalideApresEcriture(): void
    {
        $p = $this->produit();
        $this->cart->add($p, 1);
        self::assertCount(1, $this->cart->getLines());

        $this->cart->add($p, 2);
        self::assertSame(3, $this->cart->getLines()[0]->quantity, 'Le cache doit être invalidé par add().');

        $this->cart->clear();
        self::assertSame([], $this->cart->getLines(), 'Le cache doit être invalidé par clear().');
    }

    public function testLeStockDuProduitNEstJamaisDecremente(): void
    {
        $p = $this->produit(7);
        $this->cart->add($p, 4);
        $this->cart->setQuantity($p, 3);
        $this->cart->getLines();
        $this->cart->remove($p);
        $this->em->clear();

        self::assertSame(7, $this->em->find(Product::class, $p->getId())?->getStock());
    }

    public function testUneQuantiteGigantesqueEstPlafonneeSansErreur(): void
    {
        $p = $this->produit(5000);

        self::assertSame(CartService::MAX_QUANTITY, $this->cart->add($p, \PHP_INT_MAX));
        // Deuxième ajout : plus de dépassement d'entier (0 + PHP_INT_MAX devenait un float).
        self::assertSame(CartService::MAX_QUANTITY, $this->cart->add($p, \PHP_INT_MAX));
        self::assertSame(CartService::MAX_QUANTITY, $this->cart->setQuantity($p, \PHP_INT_MAX));
        self::assertSame(CartService::MAX_QUANTITY, $this->cart->getQuantity($p));
    }
}
