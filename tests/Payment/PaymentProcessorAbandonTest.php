<?php

declare(strict_types=1);

namespace App\Tests\Payment;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\PaymentRefusedException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\PaymentProcessor;
use App\Tests\Support\CreeCommandes;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Annulation d'une commande (abandon du paiement ou bouton « Annuler ») : transition `cancel` sous verrou.
 */
final class PaymentProcessorAbandonTest extends KernelTestCase
{
    use CreeCommandes;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function statutEnBase(Order $commande): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    public function testAnnulationDUneCommandeEnAttenteEstPersistee(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]]);

        self::getContainer()->get(PaymentProcessor::class)->abandon($commande);

        $this->em()->clear();
        self::assertSame(OrderStatus::Cancelled, $this->em()->find(Order::class, $commande->getId())?->getStatus());
    }

    public function testAnnulationDUneCommandePayeeEstRefusee(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]], ['pay']);

        $this->expectException(PaymentRefusedException::class);
        self::getContainer()->get(PaymentProcessor::class)->abandon($commande);
    }

    public function testReAnnulationEstRefusee(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]], ['cancel']);

        $this->expectException(PaymentRefusedException::class);
        self::getContainer()->get(PaymentProcessor::class)->abandon($commande);
    }

    /**
     * Non-régression E1 : une 2e session paie la commande entre le chargement de l'entité et l'annulation.
     * L'entité en mémoire est encore « en attente » ; seul le verrou avec relecture empêche d'écraser `paid`.
     */
    public function testAnnulationRefuseeSiLaCommandeEstPayeeEntreTemps(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]]);
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        $this->em()->getConnection()->executeStatement("UPDATE customer_order SET status = 'paid' WHERE id = ?", [$commande->getId()->toBinary()]);

        try {
            self::getContainer()->get(PaymentProcessor::class)->abandon($commande);
            self::fail('L\'annulation d\'une commande déjà payée doit être refusée.');
        } catch (PaymentRefusedException) {
            // attendu
        }

        self::assertSame('paid', $this->statutEnBase($commande));
    }
}
