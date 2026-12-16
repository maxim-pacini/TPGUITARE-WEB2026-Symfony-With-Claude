<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\PaymentProcessor;
use App\Tests\Support\CreeCommandes;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderProcessWorkflowTest extends KernelTestCase
{
    use CreeCommandes;
    use Factories;
    use ResetDatabase;

    /**
     * Ces tests portent sur la machine à états seule : le drapeau réservé à `PaymentProcessor` est fourni
     * explicitement (sans lui, `pay` et `refund` sont refusés : voir testPayEtRefundDirectsSontRefuses).
     */
    private const array CONTEXTE_PROCESSEUR = [PaymentProcessor::CONTEXT_KEY => true];

    private WorkflowInterface $workflow;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workflow = self::getContainer()->get('state_machine.order_process');
    }

    /** Chemins de transitions menant à chaque statut depuis « panier » (sans base de données). */
    private const array CHEMINS = [
        'cart' => [],
        'pending_payment' => ['checkout'],
        'paid' => ['checkout', 'pay'],
        'shipped' => ['checkout', 'pay', 'ship'],
        'cancelled' => ['checkout', 'cancel'],
        'refunded' => ['checkout', 'pay', 'refund'],
    ];

    private function commandeAuStatut(string $statut): Order
    {
        $commande = $this->nouvelleCommandeHorsBase();
        foreach (self::CHEMINS[$statut] as $transition) {
            $this->workflow->apply($commande, $transition, self::CONTEXTE_PROCESSEUR);
        }
        self::assertSame($statut, $commande->getStatus()->value, 'Précondition : la commande doit être au statut demandé.');

        return $commande;
    }

    /**
     * @return list<string>
     */
    private function transitionsActivees(Order $commande): array
    {
        $noms = array_map(static fn (Transition $t): string => $t->getName(), $this->workflow->getEnabledTransitions($commande));
        sort($noms);

        return $noms;
    }

    public function testLesPlacesCorrespondentExactementAuxCasesDeLEnum(): void
    {
        $places = array_keys($this->workflow->getDefinition()->getPlaces());
        $attendues = array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases());
        sort($places);
        sort($attendues);

        self::assertSame($attendues, $places, 'Les places du workflow doivent être exactement les cas de OrderStatus.');
        self::assertSame(['cart'], $this->workflow->getDefinition()->getInitialPlaces(), 'La place initiale doit être « cart ».');
    }

    public function testLeWorkflowEstUneMachineAEtats(): void
    {
        self::assertSame(
            ['cancel', 'checkout', 'pay', 'refund', 'ship'],
            (static function (WorkflowInterface $w): array {
                $noms = array_values(array_unique(array_map(static fn (Transition $t): string => $t->getName(), $w->getDefinition()->getTransitions())));
                sort($noms);

                return $noms;
            })($this->workflow),
        );
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function transitionsActiveesParEtat(): iterable
    {
        yield 'panier' => ['cart', ['checkout']];
        yield 'en attente de paiement' => ['pending_payment', ['cancel', 'pay']];
        yield 'payée' => ['paid', ['refund', 'ship']];
        yield 'expédiée' => ['shipped', ['refund']];
        yield 'annulée (finale)' => ['cancelled', []];
        yield 'remboursée (finale)' => ['refunded', []];
    }

    /**
     * @param list<string> $attendues
     */
    #[DataProvider('transitionsActiveesParEtat')]
    public function testTransitionsActiveesSelonLEtat(string $statut, array $attendues): void
    {
        self::assertSame($attendues, $this->transitionsActivees($this->commandeAuStatut($statut)), \sprintf('Transitions possibles depuis « %s » incorrectes.', $statut));
    }

    /** @return iterable<string, array{string, string}> */
    public static function transitionsInterdites(): iterable
    {
        $toutes = ['checkout', 'pay', 'cancel', 'ship', 'refund'];
        $autorisees = [
            'cart' => ['checkout'],
            'pending_payment' => ['pay', 'cancel'],
            'paid' => ['ship', 'refund'],
            'shipped' => ['refund'],
            'cancelled' => [],
            'refunded' => [],
        ];
        foreach ($autorisees as $statut => $ok) {
            foreach (array_diff($toutes, $ok) as $transition) {
                yield \sprintf('%s depuis %s', $transition, $statut) => [$statut, $transition];
            }
        }
    }

    #[DataProvider('transitionsInterdites')]
    public function testTransitionInterditeLeveNotEnabledTransitionException(string $statut, string $transition): void
    {
        $commande = $this->commandeAuStatut($statut);

        try {
            $this->workflow->apply($commande, $transition, self::CONTEXTE_PROCESSEUR);
            self::fail(\sprintf('« %s » ne doit pas être possible depuis « %s ».', $transition, $statut));
        } catch (NotEnabledTransitionException) {
            self::assertSame($statut, $commande->getStatus()->value, 'Le statut ne doit pas changer après un refus.');
        }
    }

    public function testPayEtRefundDirectsSontRefuses(): void
    {
        foreach (['pay' => 'pending_payment', 'refund' => 'paid'] as $transition => $depart) {
            $commande = $this->commandeAuStatut($depart);

            self::assertTrue($this->workflow->can($commande, $transition), '`can()` doit rester utilisable (workflow_can des templates).');
            try {
                $this->workflow->apply($commande, $transition);
                self::fail(\sprintf('« %s » appliqué hors PaymentProcessor aurait dû être refusé.', $transition));
            } catch (\LogicException $e) {
                self::assertStringContainsString(PaymentProcessor::class, $e->getMessage());
                self::assertSame($depart, $commande->getStatus()->value, 'Le statut ne doit pas changer après un refus.');
            }
        }
    }

    public function testChaineCompleteJusquaLExpedition(): void
    {
        $commande = $this->nouvelleCommandeHorsBase();

        $this->workflow->apply($commande, 'checkout', self::CONTEXTE_PROCESSEUR);
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        $this->workflow->apply($commande, 'pay', self::CONTEXTE_PROCESSEUR);
        self::assertSame(OrderStatus::Paid, $commande->getStatus());
        $this->workflow->apply($commande, 'ship', self::CONTEXTE_PROCESSEUR);
        self::assertSame(OrderStatus::Shipped, $commande->getStatus());
    }

    public function testRemboursementDepuisPayeeEtDepuisExpediee(): void
    {
        foreach (['paid', 'shipped'] as $depart) {
            $commande = $this->commandeAuStatut($depart);

            $this->workflow->apply($commande, 'refund', self::CONTEXTE_PROCESSEUR);

            self::assertSame(OrderStatus::Refunded, $commande->getStatus(), \sprintf('Le remboursement depuis « %s » doit aboutir.', $depart));
        }
    }

    public function testAucuneAnnulationApresPaiement(): void
    {
        foreach (['paid', 'shipped', 'refunded'] as $statut) {
            self::assertFalse($this->workflow->can($this->commandeAuStatut($statut), 'cancel'), \sprintf('« cancel » ne doit plus être possible depuis « %s ».', $statut));
        }
    }

    public function testLesEtatsFinauxNOntAucuneTransition(): void
    {
        foreach (['cancelled', 'refunded'] as $statut) {
            self::assertSame([], $this->transitionsActivees($this->commandeAuStatut($statut)), \sprintf('« %s » est un état final.', $statut));
        }
    }

    public function testLeStatutEstConserveApresFlushEtRechargement(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1000]);
        $commande = $this->creerCommande($client, [[$produit, 2]], ['pay', 'ship']);
        $id = $commande->getId();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $rechargee = $em->find(Order::class, $id);

        self::assertInstanceOf(Order::class, $rechargee);
        self::assertSame(OrderStatus::Shipped, $rechargee->getStatus(), 'Le statut doit être persisté.');
        self::assertSame(['refund'], $this->transitionsActivees($rechargee), 'Le workflow doit reprendre depuis le statut rechargé.');
        self::assertSame(2000, $rechargee->getTotalInCents());
        self::assertContainsOnlyInstancesOf(OrderItem::class, $rechargee->getItems());
    }
}
