<?php

declare(strict_types=1);

namespace App\Tests\Service\Order;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\Order\OrderCreator;
use App\Service\Order\OrderLine;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderCreatorTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private OrderCreator $creator;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->creator = self::getContainer()->get(OrderCreator::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testLaCommandeEstEnAttenteDePaiementAvecReferenceLignesEtTotal(): void
    {
        $client = UserFactory::createOne();
        $guitare = ProductFactory::createOne(['name' => 'Guitare test', 'priceInCents' => 149900, 'stock' => 3, 'imageFilename' => 'g.jpg']);
        $mediator = ProductFactory::createOne(['name' => 'Médiator', 'priceInCents' => 59, 'stock' => 100]);

        $commande = $this->creator->create($client, [new OrderLine($guitare, 2), new OrderLine($mediator, 7)]);

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus(), 'La commande doit sortir du panier par la transition « checkout ».');
        self::assertMatchesRegularExpression('/^CMD-\d{4}-\d{6}$/', $commande->getReference());
        self::assertSame(2 * 149900 + 7 * 59, $commande->getTotalInCents(), 'Total en centimes entiers.');
        self::assertCount(2, $commande->getItems());
        self::assertSame($client->getId()->toRfc4122(), $commande->getCustomer()->getId()->toRfc4122());

        $ligne = $commande->getItems()->first();
        self::assertNotFalse($ligne);
        self::assertSame('Guitare test', $ligne->getProductName());
        self::assertSame('g.jpg', $ligne->getProductImage());
        self::assertSame(149900, $ligne->getUnitPriceInCents());
        self::assertSame(2, $ligne->getQuantity());
    }

    public function testLaCommandeEstPersistee(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);

        $commande = $this->creator->create(UserFactory::createOne(), [new OrderLine($produit, 1)]);
        $this->em->clear();

        $rechargee = $this->em->find(Order::class, $commande->getId());
        self::assertInstanceOf(Order::class, $rechargee, 'La commande doit être en base à la sortie de create().');
        self::assertSame(OrderStatus::PendingPayment, $rechargee->getStatus());
        self::assertCount(1, $rechargee->getItems());
    }

    public function testLeStockNEstPasModifie(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);

        $this->creator->create(UserFactory::createOne(), [new OrderLine($produit, 3)]);
        $this->em->clear();

        self::assertSame(4, $this->em->find(Product::class, $produit->getId())?->getStock(), 'Le stock est décrémenté au paiement, pas à la création.');
    }

    public function testListeVideRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->creator->create(UserFactory::createOne(), []);
    }

    public function testDeuxCommandesOntDesReferencesDistinctesEtCroissantes(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);

        $a = $this->creator->create($client, [new OrderLine($produit, 1)]);
        $b = $this->creator->create($client, [new OrderLine($produit, 1)]);

        self::assertNotSame($a->getReference(), $b->getReference());
        self::assertSame((int) substr($a->getReference(), -6) + 1, (int) substr($b->getReference(), -6), 'Les numéros doivent se suivre.');
    }

    public function testEchecEnCoursDeRouteAnnuleToutEtNeConsommePasDeNumero(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $connexion = self::getContainer()->get(Connection::class);

        try {
            // Le même produit deux fois : addItem lève une LogicException après l'attribution de la référence.
            $this->creator->create($client, [new OrderLine($produit, 1), new OrderLine($produit, 1)]);
            self::fail('Un produit en double doit faire échouer la création.');
        } catch (\LogicException) {
        }

        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM customer_order'), 'Aucune commande ne doit rester en base.');
        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM order_item'), 'Aucune ligne ne doit rester en base.');
        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM order_reference_counter'), 'Le compteur ne doit pas avoir été consommé (rollback).');
    }

    public function testUnChangementDePrixUlterieurNeModifieJamaisLaLigne(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Ancien nom', 'priceInCents' => 10000, 'stock' => 5]);
        $commande = $this->creator->create(UserFactory::createOne(), [new OrderLine($produit, 2)]);
        $id = $commande->getId();

        $produit->setPriceInCents(99999)->setName('Nouveau nom');
        $this->em->flush();
        $this->em->clear();

        $rechargee = $this->em->find(Order::class, $id);
        self::assertNotNull($rechargee);
        $ligne = $rechargee->getItems()->first();
        self::assertNotFalse($ligne);
        self::assertSame(10000, $ligne->getUnitPriceInCents(), 'Le prix figé ne doit pas suivre le produit.');
        self::assertSame('Ancien nom', $ligne->getProductName());
        self::assertSame(20000, $rechargee->getTotalInCents());
    }
}
