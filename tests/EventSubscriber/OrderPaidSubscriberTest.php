<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Entity\Order;
use App\EventSubscriber\OrderPaidSubscriber;
use App\Payment\OrderConfirmationMailer;
use App\Tests\Support\CreeCommandes;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

final class OrderPaidSubscriberTest extends TestCase
{
    use CreeCommandes;

    public function testLAbonnementCibleLEvenementCompletedPay(): void
    {
        self::assertArrayHasKey('workflow.order_process.completed.pay', OrderPaidSubscriber::getSubscribedEvents());
    }

    public function testLeStockDeChaqueLigneEstDecremente(): void
    {
        $guitare = $this->nouveauProduitHorsBase('Guitare');
        $guitare->setStock(5);
        $mediators = $this->nouveauProduitHorsBase('Médiators');
        $mediators->setStock(10);
        $commande = $this->nouvelleCommandeHorsBase();
        $commande->addItem($guitare, 2);
        $commande->addItem($mediators, 10);

        $this->abonne()->onPaid($this->evenement($commande));

        self::assertSame(3, $guitare->getStock(), 'Le stock de la guitare doit baisser de la quantité commandée.');
        self::assertSame(0, $mediators->getStock(), 'Le stock peut tomber à zéro, pas en dessous.');
    }

    public function testUneLigneSansProduitEstIgnoree(): void
    {
        $produit = $this->nouveauProduitHorsBase();
        $produit->setStock(4);
        $commande = $this->nouvelleCommandeHorsBase();
        $commande->addItem($produit, 1);
        $ligneOrpheline = $commande->addItem($this->nouveauProduitHorsBase('Disparu'), 1);
        $this->viderLeProduit($ligneOrpheline);

        $this->abonne()->onPaid($this->evenement($commande));

        self::assertSame(3, $produit->getStock());
    }

    public function testLEmailEstMisEnFileSansEtreEnvoye(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send');
        $courrier = new OrderConfirmationMailer($mailer, new NullLogger(), 'boutique@example.test');
        $produit = $this->nouveauProduitHorsBase();
        $produit->setStock(2);
        $commande = $this->nouvelleCommandeHorsBase();
        $commande->addItem($produit, 1);

        (new OrderPaidSubscriber($courrier))->onPaid($this->evenement($commande));
        // Rien n'est parti avant l'appel explicite (après le commit) : once() le vérifie à la fin du test.
        $courrier->sendScheduled();
    }

    public function testUnSujetQuiNEstPasUneCommandeEstIgnore(): void
    {
        $evenement = new CompletedEvent(new \stdClass(), new Marking(), new Transition('pay', 'pending_payment', 'paid'));

        $this->abonne()->onPaid($evenement);

        $this->addToAssertionCount(1);
    }

    private function abonne(): OrderPaidSubscriber
    {
        return new OrderPaidSubscriber(new OrderConfirmationMailer($this->createStub(MailerInterface::class), new NullLogger(), 'boutique@example.test'));
    }

    private function evenement(Order $commande): CompletedEvent
    {
        return new CompletedEvent($commande, new Marking(), new Transition('pay', 'pending_payment', 'paid'));
    }

    private function viderLeProduit(object $ligne): void
    {
        $propriete = new \ReflectionProperty($ligne, 'product');
        $propriete->setValue($ligne, null);
    }
}
