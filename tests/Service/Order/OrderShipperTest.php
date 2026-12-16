<?php

declare(strict_types=1);

namespace App\Tests\Service\Order;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\OrderNotShippableException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\Order\OrderShipper;
use App\Tests\Support\CreeCommandes;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderShipperTest extends KernelTestCase
{
    use CreeCommandes;
    use Factories;
    use ResetDatabase;

    private function expediteur(): OrderShipper
    {
        return self::getContainer()->get(OrderShipper::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function statutEnBase(Order $commande): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    /** @param list<string> $transitions */
    private function commande(array $transitions): Order
    {
        return $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]], $transitions);
    }

    public function testExpeditionDUneCommandePayeeLaPasseEnExpedieeEtLePersiste(): void
    {
        $commande = $this->commande(['pay']);

        $this->expediteur()->ship($commande);

        self::assertSame(OrderStatus::Shipped, $commande->getStatus());
        self::assertSame('shipped', $this->statutEnBase($commande), 'Le statut « expédiée » doit être écrit en base.');
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function statutsNonExpediables(): iterable
    {
        yield 'en attente de paiement' => [[], 'pending_payment'];
        yield 'annulée' => [['cancel'], 'cancelled'];
        yield 'déjà expédiée' => [['pay', 'ship'], 'shipped'];
        yield 'remboursée' => [['pay', 'refund'], 'refunded'];
    }

    /** @param list<string> $transitions */
    #[DataProvider('statutsNonExpediables')]
    public function testExpeditionRefuseeDepuisToutAutreStatutQuePayee(array $transitions, string $statut): void
    {
        $commande = $this->commande($transitions);

        try {
            $this->expediteur()->ship($commande);
            self::fail(\sprintf('L\'expédition depuis « %s » aurait dû être refusée.', $statut));
        } catch (OrderNotShippableException $e) {
            self::assertStringContainsString('doit être payée', $e->getMessage());
        }

        self::assertSame($statut, $this->statutEnBase($commande), 'Un refus ne doit rien modifier en base.');
        self::assertSame($statut, $commande->getStatus()->value);
    }

    public function testLeStatutEstReluEnBaseAvantDeDecider(): void
    {
        $commande = $this->commande(['pay']);
        // L'objet en mémoire est encore « payée », mais la base dit « remboursée » (autre requête concurrente).
        $this->em()->getConnection()->executeStatement(
            'UPDATE customer_order SET status = ? WHERE id = ?',
            ['refunded', $commande->getId()->toBinary()],
        );
        self::assertSame(OrderStatus::Paid, $commande->getStatus(), 'Pré-condition : l\'objet en mémoire est périmé.');

        $this->expectException(OrderNotShippableException::class);
        try {
            $this->expediteur()->ship($commande);
        } finally {
            self::assertSame('refunded', $this->statutEnBase($commande), 'La commande remboursée ne doit pas devenir expédiée.');
            self::assertSame(OrderStatus::Refunded, $commande->getStatus(), 'Le refresh doit avoir relu le statut réel.');
        }
    }
}
