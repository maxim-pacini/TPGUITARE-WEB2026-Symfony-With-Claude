<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CreeCommandes;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Les trois scénarios de paiement exigés (succès, échec, abandon) et la protection des routes.
 */
final class FakePaymentControllerTest extends WebTestCase
{
    use CreeCommandes;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function statut(Order $commande): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function url(Order $commande, string $suffixe = ''): string
    {
        return '/paiement-factice/'.$commande->getId()->toRfc4122().$suffixe;
    }

    /**
     * Client connecté avec une commande en attente (stock 5, quantité 2, prix 1999).
     *
     * @return array{0: User, 1: Product, 2: Order}
     */
    private function scenario(int $stock = 5, int $quantite = 2): array
    {
        $user = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => $stock, 'priceInCents' => 1999, 'name' => 'Fabrelli Sonata']);
        $commande = $this->creerCommande($user, [[$produit, $quantite]]);
        $this->client->loginUser($user);

        return [$user, $produit, $commande];
    }

    /** Lit le jeton CSRF affiché par la page de la passerelle. */
    private function jeton(Order $commande): string
    {
        $crawler = $this->client->request('GET', $this->url($commande));
        self::assertResponseIsSuccessful();

        return (string) $crawler->filter('form input[name="_token"]')->first()->attr('value');
    }

    // --- Démarrage du paiement et affichage ----------------------------------------------------

    public function testPayerRedirigeEn303VersLaPasserelle(): void
    {
        [, , $commande] = $this->scenario();

        $this->client->request('GET', '/commande/'.$commande->getId()->toRfc4122().'/payer');

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects($this->url($commande));
    }

    public function testPayerSurUneCommandeNonPayableRenvoie404(): void
    {
        $user = UserFactory::createOne();
        $commande = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]], ['cancel']);
        $this->client->loginUser($user);

        $this->client->request('GET', '/commande/'.$commande->getId()->toRfc4122().'/payer');

        self::assertResponseStatusCodeSame(404);
    }

    public function testPayerEnAnonymeRedirigeVersLaConnexion(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]]);

        $this->client->request('GET', '/commande/'.$commande->getId()->toRfc4122().'/payer');

        self::assertResponseRedirects('http://localhost/connexion');
    }

    public function testLaPageFactriceEnAnonymeRedirigeVersLaConnexion(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]]);

        $this->client->request('GET', $this->url($commande));

        self::assertResponseRedirects('http://localhost/connexion');
    }

    public function testLeProprietaireVoitLaPasserelleAvecSesTroisBoutons(): void
    {
        [, , $commande] = $this->scenario();

        $this->client->request('GET', $this->url($commande));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $commande->getReference());
        self::assertSelectorTextContains('body', '39,98');
        self::assertSelectorExists('form[action$="/succes"] button');
        self::assertSelectorExists('form[action$="/echec"] button');
        self::assertSelectorExists('form[action$="/abandon"] button');
    }

    public function testUnAutreClientRecoit404SurLaPasserelle(): void
    {
        [, , $commande] = $this->scenario();
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', $this->url($commande));

        self::assertResponseStatusCodeSame(404);
    }

    public function testUneCommandeNonPayableRenvoie404SurLaPasserelle(): void
    {
        $user = UserFactory::createOne();
        $commande = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]], ['pay']);
        $this->client->loginUser($user);

        $this->client->request('GET', $this->url($commande));

        self::assertResponseStatusCodeSame(404);
    }

    public function testUuidInvalideRenvoie404(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/paiement-factice/pas-un-uuid');

        self::assertResponseStatusCodeSame(404);
    }

    // --- Scénario 1 : succès -------------------------------------------------------------------

    public function testSuccesPayeLaCommandeDecrementeLeStockEtEnvoieUnEmail(): void
    {
        [, $produit, $commande] = $this->scenario(5, 2);
        $jeton = $this->jeton($commande);

        $this->client->request('POST', $this->url($commande, '/succes'), ['_token' => $jeton]);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122());
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(3, $this->stock($produit), 'Le stock doit être décrémenté de la quantité commandée.');
        self::assertEmailCount(1);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Paiement accepté');
        self::assertSelectorTextContains('.order-status', 'Payée');
        self::assertSelectorNotExists('a[href$="/payer"]', 'Le bouton « Payer » disparaît une fois payée.');
    }

    public function testRejeuDuSuccesSurUneCommandePayeeRenvoie404SansSecondDebit(): void
    {
        [, $produit, $commande] = $this->scenario(5, 2);
        $jeton = $this->jeton($commande);
        $this->client->request('POST', $this->url($commande, '/succes'), ['_token' => $jeton]);

        $this->client->request('POST', $this->url($commande, '/succes'), ['_token' => $jeton]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(3, $this->stock($produit), 'Le stock ne doit être décrémenté qu\'une fois.');
    }

    public function testSuccesAvecStockInsuffisantAfficheLesProduitsEtGardeLaCommandeEnAttente(): void
    {
        [, $produit, $commande] = $this->scenario(5, 4);
        $jeton = $this->jeton($commande);
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock = 1 WHERE id = ?', [$produit->getId()->toBinary()]);

        $this->client->request('POST', $this->url($commande, '/succes'), ['_token' => $jeton]);

        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Paiement refusé');
        self::assertSelectorTextContains('.alert-error', 'Fabrelli Sonata');
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(1, $this->stock($produit));
        self::assertEmailCount(0);
        self::assertSelectorExists('a[href$="/payer"]', 'Le client peut retenter.');
    }

    // --- Scénario 2 : échec --------------------------------------------------------------------

    public function testEchecAfficheUnMessageEtLaisseLaCommandeEnAttenteRelancable(): void
    {
        [, $produit, $commande] = $this->scenario(5, 2);
        $jeton = $this->jeton($commande);

        $this->client->request('POST', $this->url($commande, '/echec'), ['_token' => $jeton]);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'fonds insuffisants');
        self::assertSelectorExists('a[href$="/payer"]', 'Le paiement doit rester relançable.');
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        self::assertEmailCount(0);

        // Relance : la passerelle est de nouveau accessible et un succès aboutit.
        $jeton = $this->jeton($commande);
        $this->client->request('POST', $this->url($commande, '/succes'), ['_token' => $jeton]);
        self::assertSame('paid', $this->statut($commande));
    }

    // --- Scénario 3 : abandon ------------------------------------------------------------------

    public function testAbandonAnnuleLaCommandeSansToucherAuStock(): void
    {
        [, $produit, $commande] = $this->scenario(5, 2);
        $jeton = $this->jeton($commande);

        $this->client->request('POST', $this->url($commande, '/abandon'), ['_token' => $jeton]);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122());
        self::assertSame('cancelled', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'annulée');
        self::assertSelectorTextContains('.order-status', 'Annulée');
        self::assertSelectorNotExists('a[href$="/payer"]');
    }

    // --- CSRF, méthodes, autorisations ---------------------------------------------------------

    /** @return iterable<string, array{string}> */
    public static function actions(): iterable
    {
        yield 'succès' => ['/succes'];
        yield 'échec' => ['/echec'];
        yield 'abandon' => ['/abandon'];
    }

    #[DataProvider('actions')]
    public function testJetonCsrfInvalideOuAbsentEstSansEffet(string $action): void
    {
        [, $produit, $commande] = $this->scenario();

        foreach ([['_token' => 'invalide'], []] as $donnees) {
            $this->client->request('POST', $this->url($commande, $action), $donnees);

            self::assertResponseStatusCodeSame(303);
            self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122());
            $this->client->followRedirect();
            self::assertSelectorTextContains('.alert-error', 'Votre session a expiré');
        }
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        self::assertEmailCount(0);
    }

    public function testLeJetonCsrfEstLieALaCommande(): void
    {
        [$user, , $commande] = $this->scenario();
        $autre = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $jetonDeLAutre = $this->jeton($autre);

        $this->client->request('POST', $this->url($commande, '/succes'), ['_token' => $jetonDeLAutre]);

        self::assertSame('pending_payment', $this->statut($commande), 'Le jeton d\'une autre commande ne doit pas être accepté.');
    }

    #[DataProvider('actions')]
    public function testLesRoutesDActionRefusentGet(string $action): void
    {
        [, , $commande] = $this->scenario();

        $this->client->request('GET', $this->url($commande, $action));

        self::assertResponseStatusCodeSame(405);
    }

    #[DataProvider('actions')]
    public function testUnAutreClientNePeutPasAgirSurLaCommande(string $action): void
    {
        [, $produit, $commande] = $this->scenario();
        $jeton = $this->jeton($commande);
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('POST', $this->url($commande, $action), ['_token' => $jeton]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
    }

    #[DataProvider('actions')]
    public function testUnAnonymeNePeutPasAgir(string $action): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]]);

        $this->client->request('POST', $this->url($commande, $action), ['_token' => 'x']);

        self::assertResponseRedirects('http://localhost/connexion');
        self::assertSame('pending_payment', $this->statut($commande));
    }

    // --- Bouton « Payer » ----------------------------------------------------------------------

    public function testLeBoutonPayerEstVisibleSeulementSiLaCommandeEstPayable(): void
    {
        $user = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $enAttente = $this->creerCommande($user, [[$produit, 1]]);
        $payee = $this->creerCommande($user, [[$produit, 1]], ['pay']);
        $annulee = $this->creerCommande($user, [[$produit, 1]], ['cancel']);
        $this->client->loginUser($user);

        $this->client->request('GET', '/commande/'.$enAttente->getId()->toRfc4122());
        self::assertSelectorExists('a[href$="/payer"]', 'Une commande en attente est payable.');

        foreach ([$payee, $annulee] as $commande) {
            $this->client->request('GET', '/commande/'.$commande->getId()->toRfc4122());
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('a[href$="/payer"]', 'Une commande '.$commande->getStatus()->value.' n\'est pas payable.');
        }
    }
}
