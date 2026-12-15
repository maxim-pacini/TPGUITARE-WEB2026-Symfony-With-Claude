<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Security\Voter\OrderVoter;
use App\Tests\Support\CreeCommandes;
use App\Workflow\OrderStatusMarkingStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Workflow\Marking;

final class OrderVoterTest extends KernelTestCase
{
    use CreeCommandes;

    private OrderVoter $voter;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->voter = new OrderVoter(self::getContainer()->get('state_machine.order_process'));
    }

    private function jeton(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private function commandeAuStatut(User $proprietaire, OrderStatus $statut): Order
    {
        $commande = new Order($proprietaire, 'CMD-2026-000001');
        (new OrderStatusMarkingStore())->setMarking($commande, new Marking([$statut->value => 1]));

        return $commande;
    }

    public function testLeProprietaireVoitSaCommande(): void
    {
        $client = new User('a@example.test', 'A', 'B');
        $commande = $this->commandeAuStatut($client, OrderStatus::Paid);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($this->jeton($client), $commande, [OrderVoter::VIEW]));
    }

    public function testUnAutreUtilisateurNeVoitPasLaCommande(): void
    {
        $commande = $this->commandeAuStatut(new User('a@example.test', 'A', 'B'), OrderStatus::PendingPayment);
        $autre = new User('b@example.test', 'C', 'D');

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($this->jeton($autre), $commande, [OrderVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($this->jeton($autre), $commande, [OrderVoter::CANCEL]));
    }

    public function testUnAdministrateurNEstPasProprietaire(): void
    {
        $commande = $this->commandeAuStatut(new User('a@example.test', 'A', 'B'), OrderStatus::PendingPayment);
        $admin = (new User('admin@example.test', 'Ad', 'Min'))->setRoles(['ROLE_ADMIN']);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($this->jeton($admin), $commande, [OrderVoter::VIEW]), 'Le rôle admin ne donne pas accès aux commandes d\'un client côté boutique.');
    }

    public function testUnAnonymeEstRefuse(): void
    {
        $commande = $this->commandeAuStatut(new User('a@example.test', 'A', 'B'), OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), $commande, [OrderVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), $commande, [OrderVoter::CANCEL]));
    }

    public function testSujetOuAttributHorsPerimetreEstAbstenu(): void
    {
        $client = new User('a@example.test', 'A', 'B');
        $commande = $this->commandeAuStatut($client, OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($this->jeton($client), new \stdClass(), [OrderVoter::VIEW]), 'Un sujet qui n\'est pas une commande doit être ignoré.');
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($this->jeton($client), $commande, ['ORDER_DELETE']), 'Un attribut inconnu doit être ignoré.');
    }

    /** @return iterable<string, array{OrderStatus}> */
    public static function tousLesStatuts(): iterable
    {
        foreach (OrderStatus::cases() as $statut) {
            yield $statut->value => [$statut];
        }
    }

    /** @return iterable<string, array{OrderStatus, bool}> */
    public static function annulationSelonLEtat(): iterable
    {
        yield 'en attente de paiement' => [OrderStatus::PendingPayment, true];
        yield 'panier' => [OrderStatus::Cart, false];
        yield 'payée' => [OrderStatus::Paid, false];
        yield 'expédiée' => [OrderStatus::Shipped, false];
        yield 'annulée' => [OrderStatus::Cancelled, false];
        yield 'remboursée' => [OrderStatus::Refunded, false];
    }

    #[DataProvider('annulationSelonLEtat')]
    public function testAnnulationSelonLEtatDeLaCommande(OrderStatus $statut, bool $attendu): void
    {
        $client = new User('a@example.test', 'A', 'B');
        $commande = $this->commandeAuStatut($client, $statut);

        $vote = $this->voter->vote($this->jeton($client), $commande, [OrderVoter::CANCEL]);

        self::assertSame($attendu ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED, $vote, \sprintf('Annulation d\'une commande « %s » : résultat inattendu.', $statut->value));
    }

    #[DataProvider('tousLesStatuts')]
    public function testLeProprietaireVoitToujoursSaCommandeQuelQueSoitLEtat(OrderStatus $statut): void
    {
        $client = new User('a@example.test', 'A', 'B');

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($this->jeton($client), $this->commandeAuStatut($client, $statut), [OrderVoter::VIEW]));
    }

    /** @return iterable<string, array{OrderStatus, bool}> */
    public static function paiementSelonLEtat(): iterable
    {
        yield 'en attente de paiement' => [OrderStatus::PendingPayment, true];
        yield 'panier' => [OrderStatus::Cart, false];
        yield 'payée' => [OrderStatus::Paid, false];
        yield 'expédiée' => [OrderStatus::Shipped, false];
        yield 'annulée' => [OrderStatus::Cancelled, false];
        yield 'remboursée' => [OrderStatus::Refunded, false];
    }

    #[DataProvider('paiementSelonLEtat')]
    public function testPaiementSelonLEtatDeLaCommande(OrderStatus $statut, bool $attendu): void
    {
        $client = new User('a@example.test', 'A', 'B');
        $commande = $this->commandeAuStatut($client, $statut);

        $vote = $this->voter->vote($this->jeton($client), $commande, [OrderVoter::PAY]);

        self::assertSame($attendu ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED, $vote, \sprintf('Paiement d\'une commande « %s » : résultat inattendu.', $statut->value));
    }

    public function testUnAutreUtilisateurNePeutPasPayerLaCommandeMemeEnAttente(): void
    {
        $commande = $this->commandeAuStatut(new User('a@example.test', 'A', 'B'), OrderStatus::PendingPayment);
        $autre = new User('b@example.test', 'C', 'D');

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($this->jeton($autre), $commande, [OrderVoter::PAY]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), $commande, [OrderVoter::PAY]), 'Un anonyme ne peut pas payer.');
    }
}
