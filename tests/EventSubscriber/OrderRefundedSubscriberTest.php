<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Entity\Order;
use App\EventSubscriber\OrderRefundedSubscriber;
use App\Tests\Support\CreeCommandes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

final class OrderRefundedSubscriberTest extends TestCase
{
    use CreeCommandes;

    public function testLAbonnementCibleLEvenementCompletedRefund(): void
    {
        self::assertArrayHasKey('workflow.order_process.completed.refund', OrderRefundedSubscriber::getSubscribedEvents());
    }

    public function testRemboursementDepuisPayeeRemetLeStockEnPlace(): void
    {
        $produit = $this->nouveauProduitHorsBase();
        $produit->setStock(3);
        $commande = $this->nouvelleCommandeHorsBase();
        $commande->addItem($produit, 2);

        (new OrderRefundedSubscriber())->onRefunded($this->evenement($commande, 'paid'));

        self::assertSame(5, $produit->getStock(), 'Depuis « paid », la quantité commandée doit retourner en stock.');
    }

    public function testRemboursementDepuisExpedieeNeTouchePasAuStock(): void
    {
        $produit = $this->nouveauProduitHorsBase();
        $produit->setStock(3);
        $commande = $this->nouvelleCommandeHorsBase();
        $commande->addItem($produit, 2);

        (new OrderRefundedSubscriber())->onRefunded($this->evenement($commande, 'shipped'));

        self::assertSame(3, $produit->getStock(), 'Depuis « shipped », le stock s\'ajuste à la main.');
    }

    public function testUneLigneSansProduitEstIgnoree(): void
    {
        $produit = $this->nouveauProduitHorsBase();
        $produit->setStock(1);
        $commande = $this->nouvelleCommandeHorsBase();
        $commande->addItem($produit, 1);
        $orpheline = $commande->addItem($this->nouveauProduitHorsBase('Disparu'), 1);
        (new \ReflectionProperty($orpheline, 'product'))->setValue($orpheline, null);

        (new OrderRefundedSubscriber())->onRefunded($this->evenement($commande, 'paid'));

        self::assertSame(2, $produit->getStock());
    }

    public function testUnSujetQuiNEstPasUneCommandeEstIgnore(): void
    {
        (new OrderRefundedSubscriber())->onRefunded(new CompletedEvent(new \stdClass(), new Marking(), new Transition('refund', 'paid', 'refunded')));

        $this->addToAssertionCount(1);
    }

    private function evenement(Order $commande, string $origine): CompletedEvent
    {
        return new CompletedEvent($commande, new Marking(), new Transition('refund', $origine, 'refunded'));
    }
}
