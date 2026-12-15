<?php

declare(strict_types=1);

namespace App\Tests\Service\Order;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\Order\OrderCancellation;
use App\Tests\Support\CreeCommandes;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderCancellationTest extends KernelTestCase
{
    use CreeCommandes;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testAnnulationDUneCommandeEnAttenteEstPersistee(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]]);

        self::getContainer()->get(OrderCancellation::class)->cancel($commande);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        self::assertSame(OrderStatus::Cancelled, $em->find(Order::class, $commande->getId())->getStatus());
    }

    public function testAnnulationDUneCommandePayeeEstRefusee(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]], ['pay']);

        $this->expectException(NotEnabledTransitionException::class);
        self::getContainer()->get(OrderCancellation::class)->cancel($commande);
    }

    public function testReAnnulationEstRefusee(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]], ['cancel']);

        $this->expectException(NotEnabledTransitionException::class);
        self::getContainer()->get(OrderCancellation::class)->cancel($commande);
    }
}
