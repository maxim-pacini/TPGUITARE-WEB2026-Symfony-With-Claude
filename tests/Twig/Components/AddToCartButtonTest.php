<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Factory\ProductFactory;
use App\Twig\Components\AddToCartButtonComponent;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\UuidV7;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AddToCartButtonTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * @param array<string, mixed> $props
     */
    private function bouton(string $productId, array $props = []): \Symfony\UX\LiveComponent\Test\TestLiveComponent
    {
        return $this->createLiveComponent(AddToCartButtonComponent::class, ['productId' => $productId] + $props, $this->client);
    }

    public function testAjoutNominalEtMessage(): void
    {
        $p = ProductFactory::createOne(['stock' => 5, 'name' => 'Marlowe Test']);

        $rendu = $this->bouton($p->getId()->toRfc4122())->call('add')->render()->toString();

        self::assertStringContainsString('Marlowe Test', $rendu);
        self::assertStringContainsString('ajouté au panier (1 dans votre panier)', $rendu);
        self::assertStringNotContainsString('msg-error', $rendu);
    }

    public function testAjoutsSuccessifsCumulentEtEmettentCartUpdated(): void
    {
        $p = ProductFactory::createOne(['stock' => 5]);
        $bouton = $this->bouton($p->getId()->toRfc4122(), ['showQuantity' => true]);

        $bouton->set('quantity', 2)->call('add');
        $rendu = $bouton->set('quantity', 2)->call('add')->render()->toString();

        self::assertStringContainsString('4 dans votre panier', $rendu);
        self::assertNotNull($bouton->getEmittedEvent($bouton->render(), 'cart:updated'), 'cart:updated doit être émis.');
    }

    public function testDepassementDuStockAffichePlafondEtMessage(): void
    {
        $p = ProductFactory::createOne(['stock' => 3]);

        $rendu = $this->bouton($p->getId()->toRfc4122(), ['showQuantity' => true])->set('quantity', 9)->call('add')->render()->toString();

        self::assertStringContainsString('Stock limité', $rendu);
        self::assertStringContainsString('msg-error', $rendu);
        self::assertStringContainsString('ramenée à 3', $rendu);
    }

    public function testProduitEpuiseBoutonDesactiveAuRendu(): void
    {
        $p = ProductFactory::createOne(['stock' => 0]);

        $rendu = $this->bouton($p->getId()->toRfc4122())->render()->toString();

        self::assertStringContainsString('disabled', $rendu);
        self::assertStringContainsString('Épuisé', $rendu);
        self::assertStringNotContainsString('data-live-action-param="add"', $rendu);
    }

    public function testProduitEpuiseActionRefuseeCoteServeur(): void
    {
        $p = ProductFactory::createOne(['stock' => 0]);
        $id = $p->getId()->toRfc4122();

        $rendu = $this->bouton($id)->call('add')->render()->toString();

        self::assertStringContainsString('indisponible', $rendu);
        $this->client->request('GET', '/panier');
        self::assertSelectorTextContains('.cart-empty', 'vide');
    }

    public function testQuantiteNulleOuNegativeRefusee(): void
    {
        $p = ProductFactory::createOne(['stock' => 5]);

        foreach ([0, -3] as $quantite) {
            $rendu = $this->bouton($p->getId()->toRfc4122(), ['showQuantity' => true])->set('quantity', $quantite)->call('add')->render()->toString();

            self::assertStringContainsString('au moins 1', $rendu, 'La quantité '.$quantite.' doit être refusée.');
            self::assertStringContainsString('msg-error', $rendu);
        }

        $this->client->request('GET', '/panier');
        self::assertSelectorTextContains('.cart-empty', 'vide');
    }

    public function testProduitInconnuAfficheProduitIntrouvable(): void
    {
        $rendu = $this->bouton((string) new UuidV7())->render()->toString();

        self::assertStringContainsString('Produit introuvable', $rendu);
    }

    public function testProductIdNonUuidAfficheProduitIntrouvable(): void
    {
        $rendu = $this->bouton('forgé')->render()->toString();

        self::assertStringContainsString('Produit introuvable', $rendu);
    }

    public function testActionSurProduitInconnuNAjouteRien(): void
    {
        $rendu = $this->bouton((string) new UuidV7())->call('add')->render()->toString();

        self::assertStringContainsString('Produit introuvable', $rendu);
        $this->client->request('GET', '/panier');
        self::assertSelectorTextContains('.cart-empty', 'vide');
    }

    public function testSansChampQuantiteIgnoreLaQuantiteEnvoyee(): void
    {
        $p = ProductFactory::createOne(['stock' => 10]);

        $bouton = $this->bouton($p->getId()->toRfc4122());
        $rendu = $bouton->set('quantity', 7)->call('add')->render()->toString();

        self::assertStringNotContainsString('type="number"', $rendu);
        self::assertStringContainsString('1 dans votre panier', $rendu);
    }

    public function testChampQuantitePresentSurLaFicheSeulement(): void
    {
        $p = ProductFactory::createOne(['stock' => 4]);
        $id = $p->getId()->toRfc4122();

        $this->client->request('GET', '/produit/'.$id);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.add-to-cart input[data-model="quantity"]');
        self::assertSelectorExists('.add-to-cart button[data-live-action-param="add"]');

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.card .add-to-cart button[data-live-action-param="add"]', 'Chaque carte doit avoir son bouton.');
        self::assertSelectorNotExists('.card input[data-model="quantity"]', 'Pas de champ quantité sur les cartes.');
    }

    public function testQuantiteMaximaleEntierEstPlafonneeSansErreur(): void
    {
        $p = ProductFactory::createOne(['stock' => 5000]);
        $bouton = $this->bouton($p->getId()->toRfc4122(), ['showQuantity' => true]);

        $rendu = $bouton->set('quantity', \PHP_INT_MAX)->call('add')->render()->toString();
        $rendu = $bouton->set('quantity', \PHP_INT_MAX)->call('add')->render()->toString();

        self::assertStringContainsString('999 dans votre panier', $rendu);
        self::assertStringNotContainsString('Stock limité', $rendu);
    }
}
