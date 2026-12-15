<?php

declare(strict_types=1);

namespace App\Tests\Service\Order;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Exception\CartChangedException;
use App\Exception\CheckoutInProgressException;
use App\Exception\EmptyCartException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\ProductRepository;
use App\Service\Cart\CartService;
use App\Service\Order\CheckoutService;
use App\Service\Order\OrderCreator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CheckoutServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Session $session;
    private CartService $cart;
    private CheckoutService $checkout;
    private LockFactory $verrous;
    private EntityManagerInterface $em;
    private User $client;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);

        $produits = self::getContainer()->get(ProductRepository::class);
        $this->cart = new CartService($stack, $produits);
        $this->verrous = new LockFactory(new InMemoryStore());
        $this->checkout = new CheckoutService($this->cart, $produits, self::getContainer()->get(OrderCreator::class), $this->verrous);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->client = UserFactory::createOne();
    }

    private function nombreDeCommandes(): int
    {
        return $this->em->getRepository(Order::class)->count([]);
    }

    private function changerStock(Product $produit, int $stock): void
    {
        $produit->setStock($stock);
        $this->em->flush();
    }

    public function testPanierVideLeveEmptyCartException(): void
    {
        $this->expectException(EmptyCartException::class);

        $this->checkout->placeOrder($this->client);
    }

    public function testSuccesCreeLaCommandeEtVideLePanier(): void
    {
        $a = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1999]);
        $b = ProductFactory::createOne(['stock' => 2, 'priceInCents' => 500]);
        $this->cart->add($a, 3);
        $this->cart->add($b, 2);

        $commande = $this->checkout->placeOrder($this->client);

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame(3 * 1999 + 2 * 500, $commande->getTotalInCents());
        self::assertCount(2, $commande->getItems());
        self::assertTrue($this->cart->isEmpty(), 'Le panier doit être vidé après la commande.');
        self::assertSame(1, $this->nombreDeCommandes());
    }

    public function testLeStockNEstPasDecremente(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->cart->add($produit, 2);

        $this->checkout->placeOrder($this->client);
        $this->em->clear();

        self::assertSame(5, $this->em->find(Product::class, $produit->getId())?->getStock());
    }

    public function testProduitSupprimeLeveCartChangedEtLaisseLePanierIntact(): void
    {
        $garde = ProductFactory::createOne(['stock' => 5]);
        $supprime = ProductFactory::createOne(['stock' => 5, 'name' => 'Disparu']);
        $this->cart->add($garde, 1);
        $this->cart->add($supprime, 2);
        $avant = $this->cart->getRawItems();
        $this->em->remove($supprime);
        $this->em->flush();

        try {
            $this->checkout->placeOrder($this->client);
            self::fail('Un produit supprimé doit faire échouer la commande.');
        } catch (CartChangedException $e) {
            self::assertNotSame([], $e->getProductNames());
        }

        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
        self::assertSame($avant, $this->cart->getRawItems(), 'Le panier doit rester intact.');
    }

    public function testStockBaisseSousLaQuantiteLeveCartChanged(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Guitare rare']);
        $this->cart->add($produit, 4);
        $avant = $this->cart->getRawItems();
        $this->changerStock($produit, 2);

        try {
            $this->checkout->placeOrder($this->client);
            self::fail('Un stock insuffisant doit faire échouer la commande.');
        } catch (CartChangedException $e) {
            self::assertSame(['Guitare rare'], $e->getProductNames());
        }

        self::assertSame(0, $this->nombreDeCommandes());
        self::assertSame($avant, $this->cart->getRawItems(), 'Le panier ne doit pas être plafonné ni vidé.');
    }

    public function testStockATrenteZeroLeveCartChanged(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);
        $this->cart->add($produit, 1);
        $this->changerStock($produit, 0);

        $this->expectException(CartChangedException::class);
        $this->checkout->placeOrder($this->client);
    }

    public function testToutesLesAnomaliesSontListeesEtRienNEstCree(): void
    {
        $a = ProductFactory::createOne(['stock' => 3, 'name' => 'A']);
        $b = ProductFactory::createOne(['stock' => 3, 'name' => 'B']);
        $c = ProductFactory::createOne(['stock' => 3, 'name' => 'C']);
        foreach ([$a, $b, $c] as $p) {
            $this->cart->add($p, 2);
        }
        $this->changerStock($a, 0);
        $this->changerStock($c, 1);

        try {
            $this->checkout->placeOrder($this->client);
            self::fail('Des anomalies de stock doivent faire échouer la commande.');
        } catch (CartChangedException $e) {
            self::assertSame(['A', 'C'], $e->getProductNames());
        }
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testVerrouDejaPrisLeveCheckoutInProgressEtNeCreeRien(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->cart->add($produit, 1);
        $verrou = $this->verrous->createLock('order-checkout-'.$this->client->getId()->toRfc4122(), 30);
        self::assertTrue($verrou->acquire(), 'Précondition : le verrou doit être pris.');

        try {
            $this->checkout->placeOrder($this->client);
            self::fail('Un verrou déjà pris doit refuser la commande.');
        } catch (CheckoutInProgressException) {
            self::assertSame(0, $this->nombreDeCommandes());
            self::assertFalse($this->cart->isEmpty(), 'Le panier doit rester intact.');
        } finally {
            $verrou->release();
        }

        $this->checkout->placeOrder($this->client);
        self::assertSame(1, $this->nombreDeCommandes(), 'Une fois le verrou libéré, la commande doit passer.');
    }

    public function testLeVerrouEstLibereApresUneErreur(): void
    {
        try {
            $this->checkout->placeOrder($this->client);
        } catch (EmptyCartException) {
        }
        $this->cart->add(ProductFactory::createOne(['stock' => 2]), 1);

        $this->checkout->placeOrder($this->client);

        self::assertSame(1, $this->nombreDeCommandes(), 'Le verrou ne doit pas rester pris après une exception.');
    }

    public function testLeVerrouNeBloquePasUnAutreClient(): void
    {
        $autre = UserFactory::createOne();
        $verrou = $this->verrous->createLock('order-checkout-'.$autre->getId()->toRfc4122(), 30);
        $verrou->acquire();
        $this->cart->add(ProductFactory::createOne(['stock' => 2]), 1);

        $commande = $this->checkout->placeOrder($this->client);

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
    }

    public function testQuantiteBruteNonPlafonneeAuStockEstDetecteeMemeSiLaSessionContientUnUuidInconnu(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);
        $this->session->set('cart', [$produit->getId()->toRfc4122() => 9, (string) new UuidV7() => 1]);

        try {
            $this->checkout->placeOrder($this->client);
            self::fail('La quantité brute (9) dépasse le stock (2) : la commande doit échouer.');
        } catch (CartChangedException $e) {
            self::assertCount(2, $e->getProductNames(), 'Le produit en excès et le produit inconnu doivent être signalés.');
        }
    }
}
