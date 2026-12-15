<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Twig\Components\AddToCartButtonComponent;
use App\Twig\Components\CartCounterComponent;
use App\Twig\Components\CartLiveComponent;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\UuidV7;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartLiveComponentTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function remplir(Product $p, int $quantite = 1): void
    {
        $this->createLiveComponent(AddToCartButtonComponent::class, ['productId' => $p->getId()->toRfc4122(), 'showQuantity' => true], $this->client)
            ->set('quantity', $quantite)->call('add');
    }

    private function panier(): TestLiveComponent
    {
        return $this->createLiveComponent(CartLiveComponent::class, [], $this->client);
    }


    public function testPanierVideAfficheLEtatVide(): void
    {
        $rendu = $this->panier()->render()->toString();

        self::assertStringContainsString('Votre panier est vide', $rendu);
        self::assertStringContainsString('Parcourir le catalogue', $rendu);
        self::assertStringNotContainsString('cart-table', $rendu);
    }

    public function testIncrementAugmenteLaQuantiteEtLeTotal(): void
    {
        $p = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 1999]);
        $this->remplir($p);
        $panier = $this->panier();

        $panier->call('increment', ['productId' => $p->getId()->toRfc4122()]);
        $rendu = $panier->render()->toString();

        self::assertStringContainsString('39,98', $rendu);
        self::assertStringContainsString('Total (2 articles)', $rendu);
        self::assertNotNull($panier->getEmittedEvent($panier->render(), 'cart:updated'));
    }

    public function testIncrementPlafonneAuStockAvecMessage(): void
    {
        $p = ProductFactory::createOne(['stock' => 2]);
        $this->remplir($p, 2);
        $panier = $this->panier();

        $rendu = $panier->call('increment', ['productId' => $p->getId()->toRfc4122()])->render()->toString();

        self::assertStringContainsString('Stock limité', $rendu);
        self::assertStringContainsString('Total (2 articles)', $rendu);
    }

    public function testDecrementDiminueEtPlancherAUn(): void
    {
        $p = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 500]);
        $this->remplir($p, 2);
        $panier = $this->panier();
        $id = $p->getId()->toRfc4122();

        $rendu = $panier->call('decrement', ['productId' => $id])->render()->toString();
        self::assertStringContainsString('Total (1 article)', $rendu);
        self::assertStringNotContainsString('1 articles', $rendu, 'Pas de pluriel pour 1 article.');

        $rendu = $panier->call('decrement', ['productId' => $id])->render()->toString();
        self::assertStringContainsString('quantité minimale est 1', $rendu);
        self::assertStringContainsString('Total (1 article)', $rendu, 'La ligne ne doit pas disparaître sous 1.');
    }

    public function testRemoveRetireLaLigne(): void
    {
        $a = ProductFactory::createOne(['stock' => 5, 'name' => 'Guitare A']);
        $b = ProductFactory::createOne(['stock' => 5, 'name' => 'Guitare B']);
        $this->remplir($a);
        $this->remplir($b);
        $panier = $this->panier();

        $rendu = $panier->call('remove', ['productId' => $a->getId()->toRfc4122()])->render()->toString();

        self::assertStringContainsString('retiré du panier', $rendu);
        self::assertStringContainsString('Total (1 article)', $rendu);
        self::assertStringContainsString('Guitare B', $rendu);
        self::assertNotNull($panier->getEmittedEvent($panier->render(), 'cart:updated'));
    }

    public function testClearVideLePanier(): void
    {
        $this->remplir(ProductFactory::createOne(['stock' => 5]));
        $this->remplir(ProductFactory::createOne(['stock' => 5]));
        $panier = $this->panier();

        $rendu = $panier->call('clear')->render()->toString();

        self::assertStringContainsString('Votre panier a été vidé', $rendu);
        self::assertStringContainsString('Votre panier est vide', $rendu);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function saisiesInvalides(): iterable
    {
        yield 'texte' => ['abc'];
        yield 'zéro' => [0];
        yield 'négative' => [-4];
        yield 'décimale' => ['2.5'];
        yield 'vide' => [''];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('saisiesInvalides')]
    public function testSaisieInvalideRefuseeEtQuantiteInchangee(mixed $saisie): void
    {
        $p = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 1000]);
        $this->remplir($p, 3);
        $panier = $this->panier();

        $rendu = $panier->set('quantities', [$p->getId()->toRfc4122() => $saisie])->render()->toString();

        self::assertStringContainsString('Quantité invalide', $rendu);
        self::assertStringContainsString('Total (3 articles)', $rendu);
        self::assertStringContainsString('30,00', $rendu);
    }

    public function testSaisieValideMetAJourLaLigne(): void
    {
        $p = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 1000]);
        $this->remplir($p, 1);

        $rendu = $this->panier()->set('quantities', [$p->getId()->toRfc4122() => '6'])->render()->toString();

        self::assertStringContainsString('60,00', $rendu);
        self::assertStringContainsString('Total (6 articles)', $rendu);
    }

    public function testSaisieSuperieureAuStockPlafonneAvecMessage(): void
    {
        $p = ProductFactory::createOne(['stock' => 4, 'priceInCents' => 1000]);
        $this->remplir($p, 1);

        $rendu = $this->panier()->set('quantities', [$p->getId()->toRfc4122() => 999])->render()->toString();

        self::assertStringContainsString('Stock limité', $rendu);
        self::assertStringContainsString('Total (4 articles)', $rendu);
    }

    public function testProductIdForgeEstIgnoreSansErreur(): void
    {
        $p = ProductFactory::createOne(['stock' => 5]);
        $autre = ProductFactory::createOne(['stock' => 5]); // existe mais n'est pas dans le panier
        $this->remplir($p, 2);
        $panier = $this->panier();

        foreach (['pas-un-uuid', (string) new UuidV7(), $autre->getId()->toRfc4122()] as $forge) {
            foreach (['increment', 'decrement', 'remove'] as $action) {
                $rendu = $panier->call($action, ['productId' => $forge])->render()->toString();
                self::assertStringContainsString('Total (2 articles)', $rendu, $action.' avec « '.$forge.' » ne doit rien modifier.');
            }
        }

        $rendu = $panier->set('quantities', [$autre->getId()->toRfc4122() => 3, 'forgé' => 9])->render()->toString();
        self::assertStringContainsString('Total (2 articles)', $rendu, 'Une saisie sur un produit hors panier doit être ignorée.');
    }

    public function testCompteurEnTeteReflèteLePanier(): void
    {
        $compteur = $this->createLiveComponent(CartCounterComponent::class, [], $this->client);
        self::assertMatchesRegularExpression('/cart-count[^>]*>.*?>\s*0\s*</s', $compteur->render()->toString());

        $this->remplir(ProductFactory::createOne(['stock' => 9]), 3);
        $this->remplir(ProductFactory::createOne(['stock' => 9]), 2);

        $compteur = $this->createLiveComponent(CartCounterComponent::class, [], $this->client);
        self::assertMatchesRegularExpression('/Nombre d\'articles : <\/span>5</', $compteur->render()->toString(), 'Le compteur doit afficher la somme des quantités.');
    }

    public function testCompteurSeRafraichitSurCartUpdated(): void
    {
        $this->remplir(ProductFactory::createOne(['stock' => 9]), 4);
        $compteur = $this->createLiveComponent(CartCounterComponent::class, [], $this->client);

        $rendu = $compteur->emit('cart:updated')->render()->toString();

        self::assertStringContainsString('>4<', $rendu);
    }

    public function testQuantiteSaisieMaximaleEntierEstPlafonneeSansErreur(): void
    {
        $p = ProductFactory::createOne(['stock' => 5000]);
        $this->remplir($p);
        $panier = $this->panier();

        $rendu = $panier->set('quantities', [$p->getId()->toRfc4122() => (string) \PHP_INT_MAX])->render()->toString();

        self::assertStringContainsString('Total (999 articles)', $rendu);
    }
}
