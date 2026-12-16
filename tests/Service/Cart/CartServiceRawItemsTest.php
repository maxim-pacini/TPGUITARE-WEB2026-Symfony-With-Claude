<?php

declare(strict_types=1);

namespace App\Tests\Service\Cart;

use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use App\Service\Cart\CartService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartServiceRawItemsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Session $session;
    private CartService $cart;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);
        $this->cart = new CartService($stack, self::getContainer()->get(ProductRepository::class));
    }

    public function testPanierVideRenvoieUnTableauVide(): void
    {
        self::assertSame([], $this->cart->getRawItems());
    }

    public function testLesQuantitesNeSontPasPlafonneesAuStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);
        $id = $produit->getId()->toRfc4122();
        $this->session->set('cart', [$id => 10]);

        self::assertSame([$id => 10], $this->cart->getRawItems(), 'getRawItems() ne doit pas plafonner au stock (contrairement à getLines()).');
        self::assertSame(3, $this->cart->getLines()[0]->quantity, 'Contrôle : getLines() plafonne bien.');
    }

    public function testLesProduitsInconnusSontConserves(): void
    {
        $inconnu = (string) new UuidV7();
        $this->session->set('cart', [$inconnu => 2]);

        self::assertSame([$inconnu => 2], $this->cart->getRawItems(), 'Aucun accès base : un UUID valide inconnu reste présent.');
    }

    public function testLesEntreesInvalidesSontEcartees(): void
    {
        $valide = (string) new UuidV7();
        $this->session->set('cart', [
            'pas-un-uuid' => 2,
            $valide => 3,
            (string) new UuidV7() => 0,
            (string) new UuidV7() => -1,
            (string) new UuidV7() => '5',
        ]);

        self::assertSame([$valide => 3], $this->cart->getRawItems(), 'UUID invalides, quantités < 1 ou non entières doivent être écartés.');
    }

    public function testSessionCorrompueRenvoieUnTableauVide(): void
    {
        $this->session->set('cart', 'n\'importe quoi');

        self::assertSame([], $this->cart->getRawItems());
    }
}
