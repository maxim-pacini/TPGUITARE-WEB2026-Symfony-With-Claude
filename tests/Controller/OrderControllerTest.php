<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CreeCommandes;
use App\Twig\Components\AddToCartButtonComponent;
use App\Twig\Components\CartLiveComponent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderControllerTest extends WebTestCase
{
    use CreeCommandes;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private const string ORIGINE = 'http://localhost';
    private const string UUID_INCONNU = '0195a000-0000-7000-8000-000000000000';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function nombreDeCommandes(): int
    {
        return $this->em()->getRepository(Order::class)->count([]);
    }

    private function ajouterAuPanier(Product $produit, int $quantite = 1): void
    {
        $this->createLiveComponent(AddToCartButtonComponent::class, ['productId' => $produit->getId()->toRfc4122(), 'showQuantity' => true], $this->client)
            ->set('quantity', $quantite)->call('add');
        // Le helper des composants Live désactive la capture des exceptions : on la rétablit.
        $this->client->catchExceptions(true);
    }

    /** Lit le jeton CSRF du formulaire de la page donnée. */
    private function jetonDuFormulaire(string $url, string $selecteurFormulaire): string
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $champ = $crawler->filter($selecteurFormulaire.' input[name="_token"]');
        self::assertCount(1, $champ, \sprintf('Le formulaire « %s » doit contenir un jeton CSRF.', $selecteurFormulaire));

        return (string) $champ->attr('value');
    }

    private function commander(?string $jeton): void
    {
        $this->client->request('POST', '/commande', null === $jeton ? [] : ['_token' => $jeton]);
    }

    /**
     * @return array{0: User, 1: Product}
     */
    private function clientConnecteAvecPanier(int $stock = 5, int $quantite = 2, int $prix = 1999): array
    {
        $user = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => $stock, 'priceInCents' => $prix, 'name' => 'Fabrelli Sonata']);
        $this->client->loginUser($user);
        $this->ajouterAuPanier($produit, $quantite);

        return [$user, $produit];
    }

    // --- Création de la commande ---------------------------------------------------------------

    public function testCommanderEnAnonymeRedirigeVersLaConnexionSansCreerDeCommande(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->ajouterAuPanier($produit);

        $this->commander('peu-importe');

        self::assertResponseRedirects('http://localhost/connexion');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testCommanderEnGetRenvoie405(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/commande');

        self::assertResponseStatusCodeSame(405);
    }

    public function testJetonCsrfAbsentOuInvalideEstRefuse(): void
    {
        [, $produit] = $this->clientConnecteAvecPanier();

        foreach ([null, 'jeton-invalide'] as $jeton) {
            $this->commander($jeton);

            self::assertResponseStatusCodeSame(303);
            self::assertResponseRedirects('/panier');
            $this->client->followRedirect();
            self::assertSelectorTextContains('.alert-error', 'Votre session a expiré');
            self::assertSelectorExists('.cart-table', 'Le panier doit rester intact.');
        }
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée sans jeton valide.');
    }

    public function testSuccesRedirigeEn303VersLaCommandeEtVideLePanier(): void
    {
        [$user] = $this->clientConnecteAvecPanier(5, 2, 1999);
        $jeton = $this->jetonDuFormulaire('/panier', 'form[action="/commande"]');

        $this->commander($jeton);

        self::assertResponseStatusCodeSame(303);
        $commandes = $this->em()->getRepository(Order::class)->findAll();
        self::assertCount(1, $commandes, 'Une commande doit être créée.');
        $commande = $commandes[0];
        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122());
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame(3998, $commande->getTotalInCents());
        self::assertSame($user->getId()->toRfc4122(), $commande->getCustomer()->getId()->toRfc4122());

        $this->client->request('GET', '/panier');
        self::assertSelectorTextContains('.cart-empty', 'Votre panier est vide');
        self::assertSelectorTextContains('a.cart-link .cart-count', '0', 'Le compteur de l\'en-tête doit être à 0.');
    }

    public function testPanierVideAfficheUnMessageEtRedirigeVersLePanier(): void
    {
        // Jeton valide obtenu via un panier rempli, puis panier vidé avant l'envoi.
        $this->clientConnecteAvecPanier();
        $jeton = $this->jetonDuFormulaire('/panier', 'form[action="/commande"]');
        $this->createLiveComponent(CartLiveComponent::class, [], $this->client)->call('clear');

        $this->commander($jeton);

        self::assertResponseRedirects('/panier');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Votre panier est vide');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testStockModifieAfficheUnMessageEtLaisseLePanierIntact(): void
    {
        [, $produit] = $this->clientConnecteAvecPanier(5, 4);
        $jeton = $this->jetonDuFormulaire('/panier', 'form[action="/commande"]');
        $produitEnBase = $this->em()->find(Product::class, $produit->getId());
        \assert($produitEnBase instanceof Product);
        $produitEnBase->setStock(1);
        $this->em()->flush();

        $this->commander($jeton);

        self::assertResponseRedirects('/panier');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Votre panier a changé');
        self::assertSelectorTextContains('.alert-error', 'Fabrelli Sonata');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testDoublePostNeCreeQuUneSeuleCommande(): void
    {
        $this->clientConnecteAvecPanier();
        $jeton = $this->jetonDuFormulaire('/panier', 'form[action="/commande"]');

        $this->commander($jeton);
        $this->commander($jeton);

        self::assertSame(1, $this->nombreDeCommandes(), 'Un second envoi ne doit pas créer de seconde commande.');
        self::assertResponseRedirects('/panier', null, 'Le second envoi trouve un panier vide.');
    }

    // --- Page de commande ------------------------------------------------------------------------

    public function testLeProprietaireVoitSaCommande(): void
    {
        $user = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 12345, 'name' => 'Guitare Atelier']);
        $commande = $this->creerCommande($user, [[$produit, 2]]);
        $this->client->loginUser($user);

        $this->client->request('GET', '/commande/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $commande->getReference());
        self::assertSelectorTextContains('.order-status', 'En attente de paiement');
        self::assertSelectorTextContains('tbody', 'Guitare Atelier');
        self::assertSelectorTextContains('.cart-total', '246,90');
        self::assertSelectorExists('form[action$="/annuler"]', 'Une commande en attente est annulable.');
    }

    public function testUnAutreClientRecoit404(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/commande/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404, 'Une commande d\'autrui ne doit pas révéler son existence.');
    }

    public function testAnonymeEstRedirigeVersLaConnexion(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]]);

        $this->client->request('GET', '/commande/'.$commande->getId()->toRfc4122());

        self::assertResponseRedirects('http://localhost/connexion');
    }

    public function testUuidInvalideOuInconnuRenvoie404(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/commande/pas-un-uuid');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/commande/'.self::UUID_INCONNU);
        self::assertResponseStatusCodeSame(404);
    }

    public function testCommandePayeeNAffichePasLeBoutonAnnuler(): void
    {
        $user = UserFactory::createOne();
        $commande = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]], ['pay']);
        $this->client->loginUser($user);

        $this->client->request('GET', '/commande/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.order-status', 'Payée');
        self::assertSelectorNotExists('form[action$="/annuler"]');
    }

    // --- Annulation ------------------------------------------------------------------------------

    public function testLeProprietaireAnnuleSaCommande(): void
    {
        $user = UserFactory::createOne();
        $commande = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $url = '/commande/'.$commande->getId()->toRfc4122();
        $this->client->loginUser($user);
        $jeton = $this->jetonDuFormulaire($url, 'form[action$="/annuler"]');

        $this->client->request('POST', $url.'/annuler', ['_token' => $jeton]);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects($url);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'a été annulée');
        self::assertSelectorTextContains('.order-status', 'Annulée');
        $this->em()->clear();
        self::assertSame(OrderStatus::Cancelled, $this->em()->find(Order::class, $commande->getId())?->getStatus());
    }

    public function testAnnulationAvecJetonInvalideEstRefusee(): void
    {
        $user = UserFactory::createOne();
        $commande = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $url = '/commande/'.$commande->getId()->toRfc4122();
        $this->client->loginUser($user);

        $this->client->request('POST', $url.'/annuler', ['_token' => 'invalide']);

        self::assertResponseRedirects($url);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Votre session a expiré');
        $this->em()->clear();
        self::assertSame(OrderStatus::PendingPayment, $this->em()->find(Order::class, $commande->getId())?->getStatus(), 'La commande ne doit pas être annulée.');
    }

    public function testReAnnulationRenvoie404(): void
    {
        $user = UserFactory::createOne();
        $commande = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $url = '/commande/'.$commande->getId()->toRfc4122();
        $this->client->loginUser($user);
        $jeton = $this->jetonDuFormulaire($url, 'form[action$="/annuler"]');
        $this->client->request('POST', $url.'/annuler', ['_token' => $jeton]);

        $this->client->request('POST', $url.'/annuler', ['_token' => $jeton]);

        self::assertResponseStatusCodeSame(404, 'Une commande déjà annulée n\'est plus annulable.');
    }

    public function testAnnulationParUnAutreClientRenvoie404(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('POST', '/commande/'.$commande->getId()->toRfc4122().'/annuler', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(404);
        $this->em()->clear();
        self::assertSame(OrderStatus::PendingPayment, $this->em()->find(Order::class, $commande->getId())?->getStatus());
    }

    public function testCommandePayeeNEstPasAnnulable(): void
    {
        $user = UserFactory::createOne();
        $commande = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]], ['pay']);
        $this->client->loginUser($user);

        $this->client->request('POST', '/commande/'.$commande->getId()->toRfc4122().'/annuler', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(404);
        $this->em()->clear();
        self::assertSame(OrderStatus::Paid, $this->em()->find(Order::class, $commande->getId())?->getStatus());
    }

    public function testAnnulationEnGetRenvoie405(): void
    {
        $user = UserFactory::createOne();
        $commande = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $this->client->loginUser($user);

        $this->client->request('GET', '/commande/'.$commande->getId()->toRfc4122().'/annuler');

        self::assertResponseStatusCodeSame(405);
    }

    // --- Liste des commandes ---------------------------------------------------------------------

    public function testMesCommandesNeListeQueLesCommandesDeLUtilisateur(): void
    {
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $mienne1 = $this->creerCommande($moi, [[$produit, 1]]);
        $mienne2 = $this->creerCommande($moi, [[$produit, 2]], ['pay']);
        $etrangere = $this->creerCommande($autre, [[$produit, 1]]);
        $this->client->loginUser($moi);

        $this->client->request('GET', '/mes-commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, 'tbody tr');
        self::assertSelectorTextContains('tbody', $mienne1->getReference());
        self::assertSelectorTextContains('tbody', $mienne2->getReference());
        self::assertSelectorTextNotContains('tbody', $etrangere->getReference());
        self::assertSelectorTextContains('tbody', 'Payée');
    }

    public function testMesCommandesSansCommandeAfficheUnMessage(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/mes-commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-empty', 'pas encore passé de commande');
    }

    public function testMesCommandesEnAnonymeRedirigeVersLaConnexion(): void
    {
        $this->client->request('GET', '/mes-commandes');

        self::assertResponseRedirects('http://localhost/connexion');
    }

    // --- Panier : bouton de commande -------------------------------------------------------------

    public function testPanierConnecteAfficheLeFormulaireDeCommandeAvecJeton(): void
    {
        $this->clientConnecteAvecPanier();

        $this->client->request('GET', '/panier');

        self::assertSelectorExists('form[action="/commande"][method="post"] input[name="_token"]');
        self::assertSelectorExists('form[action="/commande"] button[type="submit"]');
        self::assertSelectorNotExists('a[href="/panier/connexion"]');
    }

    public function testPanierAnonymeAfficheLeLienSeConnecterPourCommander(): void
    {
        $this->ajouterAuPanier(ProductFactory::createOne(['stock' => 5]));

        $this->client->request('GET', '/panier');

        self::assertSelectorTextContains('a.btn[href="/panier/connexion"]', 'Se connecter pour commander');
        self::assertSelectorNotExists('form[action="/commande"]', 'Aucun formulaire de commande pour un anonyme.');
    }

    public function testPanierConnexionRamenneAuPanierApresLaConnexion(): void
    {
        $user = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->ajouterAuPanier($produit, 2);

        $this->client->request('GET', '/panier/connexion');
        self::assertResponseRedirects('http://localhost/connexion');

        $this->client->request('POST', '/connexion', ['_username' => $user->getEmail(), '_password' => UserFactory::MOT_DE_PASSE_DEMO, '_csrf_token' => 'csrf-token'], [], ['HTTP_ORIGIN' => self::ORIGINE]);
        self::assertResponseRedirects();
        self::assertStringEndsWith('/panier/connexion', (string) $this->client->getResponse()->headers->get('Location'), 'La connexion doit revenir à la page demandée.');

        $this->client->followRedirect();
        self::assertResponseRedirects('/panier');
        $this->client->followRedirect();
        self::assertSelectorExists('.cart-table', 'Le panier doit être retrouvé après la connexion.');
        self::assertSelectorExists('form[action="/commande"]');
    }

    public function testPanierConnexionEnEtantConnecteRenvoieAuPanier(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/panier/connexion');

        self::assertResponseRedirects('/panier');
    }
}
