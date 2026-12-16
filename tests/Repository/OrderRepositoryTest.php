<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use App\Tests\Support\CreeCommandes;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderRepositoryTest extends KernelTestCase
{
    use CreeCommandes;
    use Factories;
    use ResetDatabase;

    private function repo(): OrderRepository
    {
        return self::getContainer()->get(OrderRepository::class);
    }

    /**
     * Non-régression : la requête ne renvoyait rien quand l'entité (et non son UUID typé)
     * était passée en paramètre, l'identifiant étant stocké en BINARY(16).
     */
    public function testFindByCustomerRenvoieLesCommandesDuClient(): void
    {
        $client = UserFactory::createOne();
        $commande = $this->creerCommande($client, [[ProductFactory::createOne(['stock' => 5]), 1]]);
        self::getContainer()->get('doctrine.orm.entity_manager')->clear();

        $resultat = $this->repo()->findByCustomer($client);

        self::assertCount(1, $resultat, 'La commande du client doit être trouvée.');
        self::assertTrue($commande->getId()->equals($resultat[0]->getId()));
    }

    public function testTriDeLaPlusRecenteALaPlusAncienne(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $premiere = $this->creerCommande($client, [[$produit, 1]]);
        $deuxieme = $this->creerCommande($client, [[$produit, 1]]);
        $troisieme = $this->creerCommande($client, [[$produit, 1]]);

        $references = array_map(static fn (Order $o): string => $o->getReference(), $this->repo()->findByCustomer($client));

        self::assertSame([$troisieme->getReference(), $deuxieme->getReference(), $premiere->getReference()], $references, 'Les commandes doivent être triées de la plus récente à la plus ancienne.');
    }

    public function testIsolementParClient(): void
    {
        $alice = UserFactory::createOne();
        $bob = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $deAlice = $this->creerCommande($alice, [[$produit, 1]]);
        $this->creerCommande($bob, [[$produit, 2]]);

        $resultat = $this->repo()->findByCustomer($alice);

        self::assertCount(1, $resultat);
        self::assertSame($deAlice->getReference(), $resultat[0]->getReference(), 'Un client ne doit voir que ses commandes.');
    }

    public function testClientSansCommande(): void
    {
        self::assertSame([], $this->repo()->findByCustomer(UserFactory::createOne()));
    }

    // --- Indicateurs du tableau de bord ---------------------------------------------------------

    public function testCountByStatusSansCommandeRenvoieZeroEntier(): void
    {
        $nombre = $this->repo()->countByStatus(OrderStatus::Paid);

        self::assertSame(0, $nombre, 'Sans commande, le décompte doit être l\'entier 0.');
    }

    public function testCountByStatusCompteSeulementLeStatutDemande(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 50]);
        $this->creerCommande($client, [[$produit, 1]]);
        $this->creerCommande($client, [[$produit, 1]]);
        $this->creerCommande($client, [[$produit, 1]], ['pay']);
        $this->creerCommande($client, [[$produit, 1]], ['pay', 'ship']);
        $this->creerCommande($client, [[$produit, 1]], ['cancel']);

        self::assertSame(2, $this->repo()->countByStatus(OrderStatus::PendingPayment));
        self::assertSame(1, $this->repo()->countByStatus(OrderStatus::Paid));
        self::assertSame(1, $this->repo()->countByStatus(OrderStatus::Shipped));
        self::assertSame(1, $this->repo()->countByStatus(OrderStatus::Cancelled));
        self::assertSame(0, $this->repo()->countByStatus(OrderStatus::Refunded));
    }

    public function testSumTotalInCentsListeDeStatutsVideRenvoieZero(): void
    {
        $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1000]), 1]], ['pay']);

        self::assertSame(0, $this->repo()->sumTotalInCentsByStatuses([]), 'Une liste vide ne doit rien sommer.');
    }

    public function testSumTotalInCentsSansCommandeRenvoieZeroEntier(): void
    {
        $somme = $this->repo()->sumTotalInCentsByStatuses([OrderStatus::Paid, OrderStatus::Shipped]);

        self::assertSame(0, $somme, 'Aucune commande : 0 (int), jamais null ni chaîne.');
    }

    public function testSumTotalInCentsAdditionneLesStatutsDemandesEnCentimesExacts(): void
    {
        $client = UserFactory::createOne();
        $a = ProductFactory::createOne(['stock' => 50, 'priceInCents' => 1999]);
        $b = ProductFactory::createOne(['stock' => 50, 'priceInCents' => 1]);
        $this->creerCommande($client, [[$a, 3], [$b, 2]], ['pay']);          // 5999 payée
        $this->creerCommande($client, [[$a, 1]], ['pay', 'ship']);            // 1999 expédiée
        $this->creerCommande($client, [[$a, 1]]);                             // 1999 en attente : exclue
        $this->creerCommande($client, [[$a, 1]], ['cancel']);                 // exclue
        $this->creerCommande($client, [[$a, 1]], ['pay', 'refund']);          // exclue

        $somme = $this->repo()->sumTotalInCentsByStatuses([OrderStatus::Paid, OrderStatus::Shipped]);

        self::assertSame(5999 + 1999, $somme, 'Seules les commandes payées et expédiées comptent, au centime près.');
        self::assertSame(1999, $this->repo()->sumTotalInCentsByStatuses([OrderStatus::Shipped]));
    }
}
