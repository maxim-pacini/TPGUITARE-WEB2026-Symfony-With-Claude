<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testAccueilAfficheDouzeCartes(): void
    {
        ProductFactory::createMany(25);

        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(12, 'article.card');
    }

    public function testDernierePageAfficheLeBonNombreDeCartes(): void
    {
        ProductFactory::createMany(25);

        $this->client->request('GET', '/?page=3');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'article.card');
        self::assertSelectorTextContains('nav.pagination', 'Page 3 sur 3');
    }

    public function testCatalogueVideRepondEn200(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(0, 'article.card');
    }

    public function testPagesInvalidesRepondent404(): void
    {
        ProductFactory::createMany(25);

        foreach (['0', 'abc', '999', '-1'] as $valeur) {
            $this->client->request('GET', '/?page='.$valeur);
            self::assertResponseStatusCodeSame(404, "?page=$valeur doit répondre 404.");
        }
    }

    public function testCategorieNeListeQueSesProduits(): void
    {
        $cat = CategoryFactory::createOne(['name' => 'Basses', 'slug' => 'basses']);
        $autre = CategoryFactory::createOne();
        ProductFactory::createOne(['name' => 'Basse Alpha', 'category' => $cat]);
        ProductFactory::createOne(['name' => 'Basse Beta', 'category' => $cat]);
        ProductFactory::createOne(['name' => 'Intrus Gamma', 'category' => $autre]);

        $crawler = $this->client->request('GET', '/categorie/basses');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, 'article.card');
        self::assertStringContainsString('Basse Alpha', $crawler->filter('.grid')->text());
        self::assertStringNotContainsString('Intrus Gamma', $crawler->filter('.grid')->text());
    }

    public function testSlugInconnuRepond404(): void
    {
        $this->client->request('GET', '/categorie/inexistante');

        self::assertResponseStatusCodeSame(404);
    }

    public function testFicheProduitAfficheNomPrixEtCaracteristiques(): void
    {
        $produit = ProductFactory::createOne([
            'name' => 'Guitare Test',
            'priceInCents' => 123456,
            'brand' => 'Marlowe',
            'stringCount' => 6,
            'stock' => 5,
        ]);

        $this->client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Guitare Test');
        self::assertSelectorTextContains('.price-large', "1\u{202F}234,56\u{00A0}€");
        self::assertSelectorTextContains('dl.specs', 'Marlowe');
        self::assertSelectorTextContains('dl.specs', 'Cordes');
        self::assertSelectorTextContains('.availability', '5 disponibles');
    }

    public function testProduitInexistantOuIdentifiantNonUuidRepond404(): void
    {
        $this->client->request('GET', '/produit/0190a0a0-0000-7000-8000-000000000000');
        self::assertResponseStatusCodeSame(404, 'Un UUID inconnu doit répondre 404.');

        $this->client->request('GET', '/produit/1');
        self::assertResponseStatusCodeSame(404, 'Un identifiant non UUID doit répondre 404.');
    }

    public function testBadgesDeStockEtGaucher(): void
    {
        ProductFactory::createOne(['name' => 'Rupture', 'stock' => 0]);
        ProductFactory::createOne(['name' => 'Dernier', 'stock' => 1]);
        ProductFactory::createOne(['name' => 'Gaucher', 'stock' => 5, 'leftHanded' => true]);
        ProductFactory::createOne(['name' => 'Normal', 'stock' => 5]);

        $crawler = $this->client->request('GET', '/');

        $carte = fn (string $nom) => $crawler->filter('article.card')->reduce(
            static fn ($n) => str_contains($n->filter('h2')->text(), $nom),
        );

        self::assertStringContainsString('Rupture de stock', $carte('Rupture')->filter('.badges')->text());
        self::assertStringContainsString('Dernier exemplaire', $carte('Dernier')->filter('.badges')->text());
        self::assertStringContainsString('Pour gaucher', $carte('Gaucher')->filter('.badges')->text());
        self::assertSame(1, $carte('Rupture')->filter('.badge-out')->count());
        self::assertSame(1, $carte('Dernier')->filter('.badge-last')->count());
        $texteNormal = $carte('Normal')->filter('.badges')->text();
        self::assertStringNotContainsString('Rupture de stock', $texteNormal);
        self::assertStringNotContainsString('Dernier exemplaire', $texteNormal);
        self::assertStringNotContainsString('Pour gaucher', $texteNormal);
    }

    public function testPlaceholderQuandPasDImage(): void
    {
        ProductFactory::createOne(['imageFilename' => null]);

        $this->client->request('GET', '/');

        self::assertSelectorCount(1, 'article.card .placeholder');
        self::assertSelectorCount(0, 'article.card img');
    }

    public function testLeMenuListeToutesLesCategories(): void
    {
        CategoryFactory::createOne(['name' => 'Électriques', 'slug' => 'electriques']);
        CategoryFactory::createOne(['name' => 'Acoustiques', 'slug' => 'acoustiques']);
        CategoryFactory::createOne(['name' => 'Accessoires', 'slug' => 'accessoires']);

        $this->client->request('GET', '/');

        self::assertSelectorCount(4, 'nav.main-nav li');
        foreach (['Électriques', 'Acoustiques', 'Accessoires'] as $nom) {
            self::assertSelectorTextContains('nav.main-nav', $nom);
        }
    }
}
