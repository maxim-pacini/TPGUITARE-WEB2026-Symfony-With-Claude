<?php

declare(strict_types=1);

namespace App\Tests\Story;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Commandes de démo de `client@demo.test` créées par `AppStory`.
 */
final class AppStoryCommandesTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        AppStory::load();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(self::getContainer()->getParameter('kernel.project_dir').'/var/test-uploads');
        parent::tearDown();
    }

    /** @return list<Order> */
    private function commandes(): array
    {
        return $this->em->getRepository(Order::class)->findAll();
    }

    public function testCinqCommandesPourLeClientDeDemo(): void
    {
        $client = $this->em->getRepository(User::class)->findOneBy(['email' => 'client@demo.test']);

        self::assertInstanceOf(User::class, $client);
        self::assertCount(5, $this->commandes(), 'La démo doit contenir exactement 5 commandes.');
        foreach ($this->commandes() as $commande) {
            self::assertTrue($client->getId()->equals($commande->getCustomer()->getId()), 'Toutes les commandes appartiennent à client@demo.test.');
        }
    }

    public function testLesStatutsCouvrentLeCycleDeVie(): void
    {
        $statuts = array_map(static fn (Order $o): string => $o->getStatus()->value, $this->commandes());
        sort($statuts);

        $attendus = [OrderStatus::PendingPayment, OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled, OrderStatus::Refunded];
        $attendus = array_map(static fn (OrderStatus $s): string => $s->value, $attendus);
        sort($attendus);

        self::assertSame($attendus, $statuts, 'Un statut de chaque : en attente, payée, expédiée, annulée, remboursée (jamais « panier »).');
    }

    public function testLesReferencesSontUniquesEtAuBonFormat(): void
    {
        $references = array_map(static fn (Order $o): string => $o->getReference(), $this->commandes());

        self::assertSame($references, array_unique($references), 'Les références doivent être uniques.');
        foreach ($references as $reference) {
            self::assertMatchesRegularExpression('/^CMD-\d{4}-\d{6}$/', $reference);
        }
    }

    public function testLesTotauxSontLaSommeDesLignesEnCentimes(): void
    {
        foreach ($this->commandes() as $commande) {
            $somme = 0;
            foreach ($commande->getItems() as $ligne) {
                $somme += $ligne->getUnitPriceInCents() * $ligne->getQuantity();
            }
            self::assertGreaterThan(0, $commande->getItems()->count(), 'Une commande de démo ne doit pas être vide.');
            self::assertSame($somme, $commande->getTotalInCents(), \sprintf('Total incohérent pour %s.', $commande->getReference()));
        }
    }

    public function testLesLignesSontFigeesSurLesProduitsDeDemo(): void
    {
        foreach ($this->commandes() as $commande) {
            foreach ($commande->getItems() as $ligne) {
                $produit = $ligne->getProduct();
                self::assertInstanceOf(Product::class, $produit);
                self::assertSame($produit->getName(), $ligne->getProductName());
                self::assertSame($produit->getPriceInCents(), $ligne->getUnitPriceInCents());
            }
        }
    }

    public function testLeStockSuitLesCommandesDeDemoPayees(): void
    {
        // Étape 10 : `pay` décrémente le stock, un remboursement depuis `paid` le remet ; `pending_payment`
        // et `cancelled` n'y touchent pas. Seules les commandes payées ou expédiées pèsent donc sur le stock.
        $stocks = [];
        $vendus = [];
        foreach ($this->commandes() as $commande) {
            foreach ($commande->getItems() as $ligne) {
                $stocks[$ligne->getProductName()] = $ligne->getProduct()?->getStock();
                $vendus[$ligne->getProductName()] ??= 0;
                if (\in_array($commande->getStatus(), [OrderStatus::Paid, OrderStatus::Shipped], true)) {
                    $vendus[$ligne->getProductName()] += $ligne->getQuantity();
                }
            }
        }

        $source = (new \ReflectionClassConstant(AppStory::class, 'PRODUITS'))->getValue();
        $attendus = [];
        foreach ($source as $ligne) {
            $attendus[$ligne[1]] = $ligne[3];
        }

        self::assertNotSame([], $stocks);
        foreach ($stocks as $nom => $stock) {
            self::assertSame($attendus[$nom] - $vendus[$nom], $stock, \sprintf('Stock incohérent pour « %s ».', $nom));
        }
    }

    public function testStocksExplicitesApresLesFixtures(): void
    {
        // Stocks de départ : médiators 120, jazz 80, cordes électrique 60, câble 35, accordeur 50.
        // - commande en attente (2 médiators + 1 jeu de cordes) : aucun effet ;
        // - payée (1 câble) : câble -1 ;
        // - expédiée (2 jeux de cordes + 1 accordeur) : cordes -2, accordeur -1 ;
        // - annulée (3 jazz) : aucun effet ;
        // - remboursée depuis « paid » (2 accordeurs + 1 médiators) : décrémentés puis remis, effet net nul.
        $attendus = [
            'Médiators Medium (sachet de 12)' => 120,
            'Médiators Jazz Lourds (sachet de 6)' => 80,
            'Jeu de cordes électrique 010-046' => 58,
            'Câble jack instrument 6 m' => 34,
            'Accordeur à pince chromatique' => 49,
        ];

        foreach ($attendus as $nom => $stock) {
            $produit = $this->em->getRepository(Product::class)->findOneBy(['name' => $nom]);
            self::assertInstanceOf(Product::class, $produit, \sprintf('Produit « %s » introuvable.', $nom));
            self::assertSame($stock, $produit->getStock(), \sprintf('Stock attendu pour « %s ».', $nom));
        }
    }
}
