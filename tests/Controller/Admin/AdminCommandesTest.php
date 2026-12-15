<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CreeCommandes;
use PHPUnit\Framework\Attributes\DataProvider;

final class AdminCommandesTest extends AdminWebTestCase
{
    use CreeCommandes;

    private function url(Order $commande, string $suffixe = ''): string
    {
        return '/admin/order/'.$commande->getId()->toRfc4122().$suffixe;
    }

    /** @param list<string> $transitions */
    private function commande(array $transitions, int $stock = 10, int $quantite = 2): Order
    {
        $produit = ProductFactory::createOne(['stock' => $stock, 'name' => 'Guitare de test']);

        return $this->creerCommande(UserFactory::createOne(), [[$produit, $quantite]], $transitions);
    }

    private function statutEnBase(Order $commande): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function stockEnBase(): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE name = ?', ['Guitare de test']);
    }

    /** Jeton CSRF lu dans le formulaire de l'action, sur la page de détail de la commande. */
    private function jeton(Order $commande, string $action): string
    {
        $crawler = $this->client->request('GET', $this->url($commande));
        self::assertResponseIsSuccessful();
        $champ = $crawler->filter(sprintf('form[action$="/%s"] input[name="_token"]', $action));
        self::assertCount(1, $champ, sprintf('L\'action « %s » doit être proposée avec un jeton.', $action));

        return (string) $champ->attr('value');
    }

    // --- ship ---------------------------------------------------------------------------------

    public function testExpedierAvecJetonChangeLeStatutEtAfficheUnMessage(): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();
        $jeton = $this->jeton($commande, 'ship');

        $this->poster($this->url($commande, '/ship'), ['_token' => $jeton]);

        self::assertResponseRedirects($this->client->getResponse()->headers->get('Location'));
        self::assertStringContainsString($this->url($commande), (string) $this->client->getResponse()->headers->get('Location'), 'Retour sur le détail de la commande.');
        $texte = $this->texteApresRedirection();
        self::assertStringContainsString(sprintf('La commande %s est marquée comme expédiée.', $commande->getReference()), $texte);
        self::assertSame('shipped', $this->statutEnBase($commande));
    }

    #[DataProvider('actions')]
    public function testActionSansJetonEstRefuseeSansChangement(string $action, string $statutDepart): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();

        $this->poster($this->url($commande, '/'.$action));

        $texte = $this->texteApresRedirection();
        self::assertStringContainsString('Jeton de sécurité invalide', $texte);
        self::assertSame($statutDepart, $this->statutEnBase($commande), 'Sans jeton, le statut ne doit pas changer.');
        self::assertSame(8, $this->stockEnBase(), 'Sans jeton, le stock ne doit pas changer.');
    }

    #[DataProvider('actions')]
    public function testActionAvecJetonFauxEstRefuseeSansChangement(string $action, string $statutDepart): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();

        $this->poster($this->url($commande, '/'.$action), ['_token' => 'jeton-forge']);

        self::assertStringContainsString('Jeton de sécurité invalide', $this->texteApresRedirection());
        self::assertSame($statutDepart, $this->statutEnBase($commande));
    }

    /** @return iterable<string, array{string, string}> */
    public static function actions(): iterable
    {
        yield 'ship' => ['ship', 'paid'];
        yield 'refund' => ['refund', 'paid'];
    }

    public function testLeJetonEstPropreALActionEtALaCommande(): void
    {
        $a = $this->commande(['pay']);
        $b = $this->commande(['pay']);
        $this->connecterAdmin();
        $jetonExpedierA = $this->jeton($a, 'ship');

        // Jeton « ship » de A rejoué sur « refund » de A, puis sur « ship » de B.
        $this->poster($this->url($a, '/refund'), ['_token' => $jetonExpedierA]);
        self::assertStringContainsString('Jeton de sécurité invalide', $this->texteApresRedirection());
        $this->poster($this->url($b, '/ship'), ['_token' => $jetonExpedierA]);
        self::assertStringContainsString('Jeton de sécurité invalide', $this->texteApresRedirection());

        self::assertSame('paid', $this->statutEnBase($a));
        self::assertSame('paid', $this->statutEnBase($b));
    }

    #[DataProvider('actions')]
    public function testActionEnGetRenvoie405(string $action, string $statutDepart): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();

        $this->client->request('GET', $this->url($commande, '/'.$action));

        self::assertResponseStatusCodeSame(405);
        self::assertSame($statutDepart, $this->statutEnBase($commande));
    }

    public function testRejeuDeLExpeditionEstRefuseProprement(): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();
        $jeton = $this->jeton($commande, 'ship');
        $this->poster($this->url($commande, '/ship'), ['_token' => $jeton]);
        $this->client->followRedirect();

        $this->poster($this->url($commande, '/ship'), ['_token' => $jeton]);

        $texte = $this->texteApresRedirection();
        self::assertStringContainsString('doit être payée', $texte, 'Le rejeu doit produire un message d\'erreur, pas une erreur 500.');
        self::assertSame('shipped', $this->statutEnBase($commande));
    }

    /**
     * Le jeton est valide (obtenu quand la commande était payée) mais le statut a changé entre-temps
     * (autre onglet, autre administrateur) : refus propre, sans 500 ni changement.
     */
    #[DataProvider('statutsRefusesPourExpedier')]
    public function testExpedierDepuisUnStatutNonPayeEstRefuseAvecUnMessage(string $statut): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();
        $jeton = $this->jeton($commande, 'ship');
        $this->em()->getConnection()->executeStatement('UPDATE customer_order SET status = ? WHERE id = ?', [$statut, $commande->getId()->toBinary()]);

        $this->poster($this->url($commande, '/ship'), ['_token' => $jeton]);

        self::assertStringContainsString('doit être payée', $this->texteApresRedirection());
        self::assertSame($statut, $this->statutEnBase($commande));
    }

    /** @return iterable<string, array{string}> */
    public static function statutsRefusesPourExpedier(): iterable
    {
        yield 'en attente' => ['pending_payment'];
        yield 'annulée' => ['cancelled'];
        yield 'remboursée' => ['refunded'];
        yield 'déjà expédiée' => ['shipped'];
    }

    public function testRejeuDuRemboursementNeRemetPasLeStockDeuxFois(): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();
        $jeton = $this->jeton($commande, 'refund');
        $this->poster($this->url($commande, '/refund'), ['_token' => $jeton]);
        $this->client->followRedirect();
        self::assertSame(10, $this->stockEnBase());

        $this->poster($this->url($commande, '/refund'), ['_token' => $jeton]);

        self::assertStringContainsString('ne peut pas être remboursée', $this->texteApresRedirection());
        self::assertSame('refunded', $this->statutEnBase($commande));
        self::assertSame(10, $this->stockEnBase(), 'Le stock ne doit être remis en place qu\'une seule fois.');
    }

    // --- refund -------------------------------------------------------------------------------

    public function testRemboursementDepuisPayeeRemetLeStockEnPlace(): void
    {
        $commande = $this->commande(['pay'], stock: 10, quantite: 3);
        self::assertSame(7, $this->stockEnBase(), 'Pré-condition : le paiement a décrémenté le stock.');
        $this->connecterAdmin();
        $jeton = $this->jeton($commande, 'refund');

        $this->poster($this->url($commande, '/refund'), ['_token' => $jeton]);

        $texte = $this->texteApresRedirection();
        self::assertStringContainsString('est remboursée ; le stock des produits a été remis en place', $texte);
        self::assertSame('refunded', $this->statutEnBase($commande));
        self::assertSame(10, $this->stockEnBase(), 'Le stock doit retrouver sa valeur d\'avant paiement.');
    }

    public function testRemboursementDepuisExpedieeNeRemetPasLeStockEtLePrecise(): void
    {
        $commande = $this->commande(['pay', 'ship'], stock: 10, quantite: 3);
        $this->connecterAdmin();
        $jeton = $this->jeton($commande, 'refund');

        $this->poster($this->url($commande, '/refund'), ['_token' => $jeton]);

        $texte = $this->texteApresRedirection();
        self::assertStringContainsString('Elle était expédiée : le stock n\'a pas été remis en place', $texte);
        self::assertSame('refunded', $this->statutEnBase($commande));
        self::assertSame(7, $this->stockEnBase(), 'Depuis « expédiée », le stock ne doit pas bouger.');
    }

    #[DataProvider('statutsRefusesPourRembourser')]
    public function testRembourserDepuisUnStatutNonRemboursableEstRefuseAvecUnMessage(string $statut): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();
        $jeton = $this->jeton($commande, 'refund');
        $this->em()->getConnection()->executeStatement('UPDATE customer_order SET status = ? WHERE id = ?', [$statut, $commande->getId()->toBinary()]);

        $this->poster($this->url($commande, '/refund'), ['_token' => $jeton]);

        self::assertStringContainsString('ne peut pas être remboursée', $this->texteApresRedirection());
        self::assertSame($statut, $this->statutEnBase($commande));
        self::assertSame(8, $this->stockEnBase(), 'Un remboursement refusé ne doit pas toucher au stock.');
    }

    /** @return iterable<string, array{string}> */
    public static function statutsRefusesPourRembourser(): iterable
    {
        yield 'en attente' => ['pending_payment'];
        yield 'annulée' => ['cancelled'];
        yield 'déjà remboursée' => ['refunded'];
    }

    // --- Actions affichées selon le statut -------------------------------------------------------

    /** @return iterable<string, array{list<string>, bool, bool}> */
    public static function actionsParStatut(): iterable
    {
        yield 'en attente' => [[], false, false];
        yield 'payée' => [['pay'], true, true];
        yield 'expédiée' => [['pay', 'ship'], false, true];
        yield 'annulée' => [['cancel'], false, false];
        yield 'remboursée' => [['pay', 'refund'], false, false];
    }

    /** @param list<string> $transitions */
    #[DataProvider('actionsParStatut')]
    public function testLesActionsAfficheesDependentDuStatut(array $transitions, bool $expedier, bool $rembourser): void
    {
        $commande = $this->commande($transitions);
        $this->connecterAdmin();

        foreach ([$this->url($commande), '/admin/order'] as $page) {
            $crawler = $this->client->request('GET', $page);
            self::assertResponseIsSuccessful();
            self::assertCount($expedier ? 1 : 0, $crawler->filter('form[action$="/ship"]'), sprintf('Action « ship » sur %s.', $page));
            self::assertCount($rembourser ? 1 : 0, $crawler->filter('form[action$="/refund"]'), sprintf('Action « refund » sur %s.', $page));
        }
    }

    /**
     * Non-régression (bug trouvé à l'écriture des tests) : chaque formulaire d'action POST doit pouvoir être
     * soumis par son bouton. EasyAdmin ne soumet un `<button type="button">` que s'il demande une confirmation
     * (JavaScript `data-action-confirmation`) ; sinon le clic ne fait rien.
     */
    public function testChaqueBoutonDActionPeutSoumettreSonFormulaire(): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->url($commande));

        foreach (['ship', 'refund'] as $action) {
            $bouton = $crawler->filter(sprintf('form[action$="/%s"] button', $action));
            self::assertCount(1, $bouton);
            $soumet = 'submit' === $bouton->attr('type') || 'true' === $bouton->attr('data-action-confirmation');
            self::assertTrue($soumet, sprintf('Le bouton « %s » (type=%s) ne soumet pas son formulaire dans un navigateur.', $action, (string) $bouton->attr('type')));
        }
    }

    // --- Lecture seule ------------------------------------------------------------------------

    public function testCreationModificationEtSuppressionSontInterdites(): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/order/new');
        self::assertResponseStatusCodeSame(403, 'La création est désactivée.');

        $this->client->request('GET', $this->url($commande, '/edit'));
        self::assertResponseStatusCodeSame(403, 'La modification est désactivée.');

        $this->poster($this->url($commande, '/delete'));
        self::assertResponseStatusCodeSame(403, 'La suppression est désactivée.');

        self::assertSame('paid', $this->statutEnBase($commande));
        self::assertSame(1, $this->em()->getRepository(Order::class)->count([]), 'La commande doit être conservée.');
    }

    public function testSuppressionEnMasseEstRefusee(): void
    {
        $commande = $this->commande(['pay']);
        $this->connecterAdmin();

        $this->poster('/admin/order/batch-delete', [
            'batchActionName' => 'batchDelete',
            'entityFqcn' => Order::class,
            'batchActionCsrfToken' => 'jeton-forge',
            'batchActionEntityIds' => [$commande->getId()->toRfc4122()],
        ]);

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), 'Le refus ne doit pas être une erreur serveur.');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->em()->getRepository(Order::class)->count([]));
    }

    public function testCommandeInconnueRenvoie404(): void
    {
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/order/0195a000-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeDetailAfficheLesLignesFigeesEtLeTotal(): void
    {
        $commande = $this->commande(['pay'], quantite: 2);
        $this->connecterAdmin();

        $this->client->request('GET', $this->url($commande));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Guitare de test');
        self::assertSelectorTextContains('body', $commande->getReference());
        self::assertSelectorTextContains('body', 'Payée');
    }
}
