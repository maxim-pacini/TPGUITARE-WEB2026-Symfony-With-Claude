<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Factory\ProductFactory;
use App\Twig\Components\AddToCartButtonComponent;
use App\Twig\Components\CartLiveComponent;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Test de fumée des composants panier (la suite complète viendra avec `testeur`).
 */
final class CartComponentsTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testAjoutPlafonneAuStock(): void
    {
        $client = static::createClient();
        $product = ProductFactory::createOne(['stock' => 2]);

        $component = $this->createLiveComponent(AddToCartButtonComponent::class, ['productId' => $product->getId()->toRfc4122(), 'showQuantity' => true], $client);
        $rendered = $component->set('quantity', 5)->call('add')->render()->toString();

        self::assertStringContainsString('Stock limité', $rendered);

        $client->request('GET', '/panier');
        self::assertSelectorExists('input[data-model="on(change)|quantities['.$product->getId()->toRfc4122().']"]');
    }

    public function testLignePanierMiseAJourParSaisieEtSuppression(): void
    {
        $client = static::createClient();
        $product = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 1000]);
        $id = $product->getId()->toRfc4122();

        $this->createLiveComponent(AddToCartButtonComponent::class, ['productId' => $id], $client)->call('add');

        $cart = $this->createLiveComponent(CartLiveComponent::class, [], $client);
        $cart->set('quantities', [$id => 4]);
        self::assertStringContainsString('40,00', $cart->render()->toString());

        $cart->call('remove', ['productId' => $id]);
        self::assertStringContainsString('Votre panier est vide', $cart->render()->toString());
    }
}
