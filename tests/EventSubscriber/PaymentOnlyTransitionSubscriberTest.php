<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\EventSubscriber\PaymentOnlyTransitionSubscriber;
use App\Payment\PaymentProcessor;
use App\Tests\Support\CreeCommandes;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * M2 : `pay` et `refund` ne s'appliquent que via le contexte posé par PaymentProcessor.
 * Pas de base de données : les commandes restent hors base (le statut est écrit par le marking store).
 */
final class PaymentOnlyTransitionSubscriberTest extends KernelTestCase
{
    use CreeCommandes;

    private WorkflowInterface $workflow;

    protected function setUp(): void
    {
        self::bootKernel();
        $workflow = self::getContainer()->get('state_machine.order_process');
        \assert($workflow instanceof WorkflowInterface);
        $this->workflow = $workflow;
    }

    private function commandeAuStatut(string $statut): Order
    {
        $commande = $this->nouvelleCommandeHorsBase();
        $chemins = ['pending_payment' => ['checkout'], 'paid' => ['checkout', 'pay'], 'shipped' => ['checkout', 'pay', 'ship']];
        foreach ($chemins[$statut] as $transition) {
            $this->workflow->apply($commande, $transition, [PaymentProcessor::CONTEXT_KEY => true]);
        }

        return $commande;
    }

    public function testLAbonnementCibleLesTransitionsPayEtRefund(): void
    {
        self::assertSame(
            ['workflow.order_process.transition.pay', 'workflow.order_process.transition.refund'],
            array_keys(PaymentOnlyTransitionSubscriber::getSubscribedEvents()),
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function transitionsReservees(): iterable
    {
        yield 'pay' => ['pending_payment', 'pay'];
        yield 'refund depuis payée' => ['paid', 'refund'];
        yield 'refund depuis expédiée' => ['shipped', 'refund'];
    }

    #[DataProvider('transitionsReservees')]
    public function testApplicationDirecteSansContexteEstRefusee(string $depart, string $transition): void
    {
        $commande = $this->commandeAuStatut($depart);

        try {
            $this->workflow->apply($commande, $transition);
            self::fail(\sprintf('« %s » sans contexte aurait dû être refusée.', $transition));
        } catch (\LogicException $e) {
            self::assertStringContainsString(PaymentProcessor::class, $e->getMessage());
            self::assertSame($depart, $commande->getStatus()->value, 'Le statut ne doit pas changer après un refus.');
        }
    }

    public function testContexteAvecDrapeauFaussementRenseigneEstRefuse(): void
    {
        $commande = $this->commandeAuStatut('paid');

        foreach ([false, 1, 'true', null] as $valeur) {
            try {
                $this->workflow->apply($commande, 'refund', [PaymentProcessor::CONTEXT_KEY => $valeur]);
                self::fail('Seul le booléen true doit être accepté.');
            } catch (\LogicException) {
                self::assertSame(OrderStatus::Paid, $commande->getStatus());
            }
        }
    }

    #[DataProvider('transitionsReservees')]
    public function testApplicationAvecLeContexteDuProcesseurEstAcceptee(string $depart, string $transition): void
    {
        $commande = $this->commandeAuStatut($depart);

        $this->workflow->apply($commande, $transition, [PaymentProcessor::CONTEXT_KEY => true]);

        self::assertSame('pay' === $transition ? OrderStatus::Paid : OrderStatus::Refunded, $commande->getStatus());
    }

    public function testCanNEstPasAffecte(): void
    {
        self::assertTrue($this->workflow->can($this->commandeAuStatut('pending_payment'), 'pay'), '`can(pay)` doit rester vrai (workflow_can des templates).');
        self::assertTrue($this->workflow->can($this->commandeAuStatut('paid'), 'refund'));
        self::assertCount(2, $this->workflow->getEnabledTransitions($this->commandeAuStatut('paid')), 'Depuis « paid » : ship et refund restent listées.');
    }

    public function testLesAutresTransitionsNeSontPasConcernees(): void
    {
        $commande = $this->nouvelleCommandeHorsBase();

        $this->workflow->apply($commande, 'checkout');
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        $this->workflow->apply($commande, 'cancel');
        self::assertSame(OrderStatus::Cancelled, $commande->getStatus());

        $payee = $this->commandeAuStatut('paid');
        $this->workflow->apply($payee, 'ship');
        self::assertSame(OrderStatus::Shipped, $payee->getStatus(), '`ship` n\'exige pas le contexte du processeur.');
    }
}
