<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Twig\Components\AddToCartButtonComponent;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartControllerTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private const string ORIGINE = 'http://localhost';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function ajouter(string $uuid, int $quantite = 1): void
    {
        $this->createLiveComponent(AddToCartButtonComponent::class, ['productId' => $uuid, 'showQuantity' => true], $this->client)
            ->set('quantity', $quantite)->call('add');
    }

    public function testPanierVideRepond200(): void
    {
        $this->client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Mon panier');
        self::assertSelectorTextContains('.cart-empty', 'Votre panier est vide');
    }

    public function testPanierRempliAfficheLesLignesEtLeTotal(): void
    {
        $p = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 12345, 'name' => 'Fabrelli Sonata']);
        $this->ajouter($p->getId()->toRfc4122(), 2);

        $this->client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-table', 'Fabrelli Sonata');
        self::assertSelectorTextContains('.cart-total', '246,90');
    }

    public function testPanierEnPostRenvoie405(): void
    {
        $this->client->request('POST', '/panier');

        self::assertResponseStatusCodeSame(405);
    }

    public function testCatalogueEtFicheRepondent200AvecLeBouton(): void
    {
        $produits = ProductFactory::createMany(3, ['stock' => 3]);

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(3, '.card .add-to-cart button[data-live-action-param="add"]');
        self::assertSelectorExists('a.cart-link .cart-count');

        $this->client->request('GET', '/produit/'.$produits[0]->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.add-to-cart button[data-live-action-param="add"]');
    }

    public function testCarteDeProduitEpuiseAfficheBoutonDesactive(): void
    {
        ProductFactory::createOne(['stock' => 0]);

        $this->client->request('GET', '/');

        self::assertSelectorExists('.card .add-to-cart button[disabled]');
        self::assertSelectorNotExists('.card .add-to-cart button[data-live-action-param="add"]');
    }

    public function testPanierSurvitALaConnexion(): void
    {
        $p = ProductFactory::createOne(['stock' => 5]);
        $user = UserFactory::createOne();
        $this->ajouter($p->getId()->toRfc4122(), 3);

        $this->client->request('POST', '/connexion', ['_username' => $user->getEmail(), '_password' => UserFactory::MOT_DE_PASSE_DEMO, '_csrf_token' => 'csrf-token'], [], ['HTTP_ORIGIN' => self::ORIGINE]);
        self::assertResponseRedirects();

        $this->client->request('GET', '/panier');
        self::assertSelectorExists('.cart-table', 'Le panier doit survivre à la connexion (stratégie migrate).');
        self::assertSelectorTextContains('.cart-table tfoot th', 'Total (3 articles)');
    }

    /**
     * Documente le comportement actuel : la déconnexion invalide la session, donc le panier est perdu.
     */
    public function testPanierPerduALaDeconnexion(): void
    {
        $p = ProductFactory::createOne(['stock' => 5]);
        $user = UserFactory::createOne();
        $this->client->request('POST', '/connexion', ['_username' => $user->getEmail(), '_password' => UserFactory::MOT_DE_PASSE_DEMO, '_csrf_token' => 'csrf-token'], [], ['HTTP_ORIGIN' => self::ORIGINE]);
        $this->ajouter($p->getId()->toRfc4122(), 2);
        $this->client->request('GET', '/panier');
        self::assertSelectorExists('.cart-table');

        $this->client->request('POST', '/deconnexion', ['_csrf_token' => 'csrf-token'], [], ['HTTP_ORIGIN' => self::ORIGINE]);
        self::assertResponseRedirects('/');

        $this->client->request('GET', '/panier');
        self::assertSelectorTextContains('.cart-empty', 'Votre panier est vide');
    }
}
