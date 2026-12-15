<?php

declare(strict_types=1);

namespace App\Tests\Payment;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\EventSubscriber\OrderPaidSubscriber;
use App\Exception\PaymentRefusedException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\OrderConfirmationMailer;
use App\Payment\PaymentProcessor;
use App\Payment\ProductStockLocker;
use App\Tests\Support\CreeCommandes;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PaymentProcessorTest extends KernelTestCase
{
    use CreeCommandes;
    use Factories;
    use ResetDatabase;

    private PaymentProcessor $processeur;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->processeur = self::getContainer()->get(PaymentProcessor::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function statutEnBase(Order $commande): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    /** Supprime le produit lié à une ligne, comme le fait `ON DELETE SET NULL`. */
    private function orphelin(Order $commande, int $index): void
    {
        $ligne = $commande->getItems()->get($index);
        \assert($ligne instanceof OrderItem);
        $this->em()->getConnection()->executeStatement('UPDATE order_item SET product_id = NULL WHERE id = ?', [$ligne->getId()]);
        $this->em()->clear();
    }

    // --- pay() ---------------------------------------------------------------------------------

    public function testPaiementNominalPasseEnPayeeDecrementeLeStockEtEnvoieUnEmail(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]]);

        $this->processeur->pay($commande);

        self::assertSame(OrderStatus::Paid, $commande->getStatus());
        self::assertSame('paid', $this->statutEnBase($commande), 'Le statut doit être persisté.');
        self::assertSame(3, $this->stockEnBase($produit), 'Le stock doit être décrémenté de la quantité commandée en base.');
        self::assertEmailCount(1, message: 'Un seul email de confirmation doit partir.');
    }

    public function testLEmailDeConfirmationContientLesInformationsDeLaCommande(): void
    {
        $client = UserFactory::createOne(['email' => 'camille@example.test', 'firstName' => 'Camille', 'lastName' => 'Dupont']);
        $guitare = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 12345, 'name' => 'Guitare Atelier']);
        $mediators = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 590, 'name' => 'Médiators']);
        $commande = $this->creerCommande($client, [[$guitare, 1], [$mediators, 3]]);

        $this->processeur->pay($commande);

        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'to', 'camille@example.test');
        self::assertEmailAddressContains($email, 'from', self::getContainer()->getParameter('app.mail_from'));
        self::assertEmailHeaderSame($email, 'subject', 'Confirmation de votre commande '.$commande->getReference());
        // 12345 + 3 x 590 = 14115 centimes
        foreach (['Guitare Atelier', 'Médiators', $commande->getReference(), '141,15'] as $attendu) {
            self::assertEmailTextBodyContains($email, $attendu);
            self::assertEmailHtmlBodyContains($email, $attendu);
        }
    }

    public function testStockInsuffisantRefuseLePaiementEtNeModifieRien(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Fabrelli Sonata']);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 4]]);
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock = 1 WHERE id = ?', [$produit->getId()->toBinary()]);

        try {
            $this->processeur->pay($commande);
            self::fail('Le paiement aurait dû être refusé.');
        } catch (PaymentRefusedException $e) {
            self::assertCount(1, $e->getReasons());
            self::assertStringContainsString('Fabrelli Sonata', $e->getReasons()[0]);
            self::assertStringContainsString('4 demandé', $e->getReasons()[0]);
            self::assertStringContainsString('1 disponible', $e->getReasons()[0]);
        }

        self::assertSame('pending_payment', $this->statutEnBase($commande));
        self::assertSame(1, $this->stockEnBase($produit));
        self::assertEmailCount(0, message: 'Aucun email en cas de refus.');
        self::assertTrue($this->em()->isOpen(), 'L\'EntityManager doit rester ouvert après un refus.');
    }

    public function testPlusieursLignesDontUneInsuffisanteNeDecrementeRien(): void
    {
        $abondant = ProductFactory::createOne(['stock' => 10, 'name' => 'Cordes']);
        $rare = ProductFactory::createOne(['stock' => 1, 'name' => 'Guitare rare']);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$abondant, 2], [$rare, 1]]);
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock = 0 WHERE id = ?', [$rare->getId()->toBinary()]);

        try {
            $this->processeur->pay($commande);
            self::fail('Le paiement aurait dû être refusé.');
        } catch (PaymentRefusedException $e) {
            self::assertStringContainsString('Guitare rare', implode(' ', $e->getReasons()));
            self::assertStringNotContainsString('Cordes', implode(' ', $e->getReasons()));
        }

        self::assertSame(10, $this->stockEnBase($abondant), 'La ligne suffisante ne doit pas être décrémentée.');
        self::assertSame('pending_payment', $this->statutEnBase($commande));
        self::assertEmailCount(0);
    }

    public function testPlusieursLignesInsuffisantesSontToutesNommees(): void
    {
        $a = ProductFactory::createOne(['stock' => 1, 'name' => 'Produit A']);
        $b = ProductFactory::createOne(['stock' => 1, 'name' => 'Produit B']);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$a, 1], [$b, 1]]);
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock = 0 WHERE id IN (?, ?)', [$a->getId()->toBinary(), $b->getId()->toBinary()]);

        try {
            $this->processeur->pay($commande);
            self::fail('Le paiement aurait dû être refusé.');
        } catch (PaymentRefusedException $e) {
            self::assertCount(2, $e->getReasons());
        }
    }

    public function testLigneSansProduitRefuseLePaiement(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Guitare supprimée']);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 1]]);
        $this->orphelin($commande, 0);
        $commande = $this->em()->find(Order::class, $commande->getId());
        \assert($commande instanceof Order);

        try {
            $this->processeur->pay($commande);
            self::fail('Le paiement aurait dû être refusé.');
        } catch (PaymentRefusedException $e) {
            self::assertStringContainsString('Guitare supprimée', $e->getReasons()[0], 'Le nom figé dans la ligne doit apparaître.');
            self::assertStringContainsString('plus au catalogue', $e->getReasons()[0]);
        }

        self::assertSame('pending_payment', $this->statutEnBase($commande));
        self::assertEmailCount(0);
    }

    /** @return iterable<string, array{list<string>}> */
    public static function transitionsVersUnStatutNonPayable(): iterable
    {
        yield 'déjà payée' => [['pay']];
        yield 'annulée' => [['cancel']];
        yield 'expédiée' => [['pay', 'ship']];
        yield 'remboursée' => [['pay', 'refund']];
    }

    /** @param list<string> $transitions */
    #[\PHPUnit\Framework\Attributes\DataProvider('transitionsVersUnStatutNonPayable')]
    public function testCommandeNonEnAttenteDePaiementEstRefusee(array $transitions): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 1]]);
        $workflow = self::getContainer()->get('state_machine.order_process');
        \assert($workflow instanceof WorkflowInterface);
        foreach ($transitions as $transition) {
            // Préparation d'état : le drapeau réservé au processeur est fourni explicitement (M2).
            $workflow->apply($commande, $transition, [PaymentProcessor::CONTEXT_KEY => true]);
        }
        $this->em()->flush();
        $statutAvant = $this->statutEnBase($commande);
        $stockAvant = $this->stockEnBase($produit);

        try {
            $this->processeur->pay($commande);
            self::fail('Le paiement aurait dû être refusé.');
        } catch (PaymentRefusedException $e) {
            self::assertStringContainsString('plus en attente de paiement', $e->getReasons()[0]);
        }

        self::assertSame($statutAvant, $this->statutEnBase($commande));
        self::assertSame($stockAvant, $this->stockEnBase($produit), 'Un paiement refusé ne touche jamais au stock.');
    }

    public function testRejeuDuPaiementNeDecrementePasDeuxFoisLeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]]);
        $this->processeur->pay($commande);

        $this->expectException(PaymentRefusedException::class);
        try {
            $this->processeur->pay($commande);
        } finally {
            self::assertSame(3, $this->stockEnBase($produit));
            self::assertEmailCount(1);
        }
    }

    public function testDeuxCommandesSurLeDernierExemplaireLaSecondeEstRefusee(): void
    {
        $produit = ProductFactory::createOne(['stock' => 1, 'name' => 'Dernier exemplaire']);
        $premiere = $this->creerCommande(UserFactory::createOne(), [[$produit, 1]]);
        $seconde = $this->creerCommande(UserFactory::createOne(), [[$produit, 1]]);

        $this->processeur->pay($premiere);

        try {
            $this->processeur->pay($seconde);
            self::fail('La seconde commande aurait dû être refusée : plus de stock.');
        } catch (PaymentRefusedException $e) {
            self::assertStringContainsString('Dernier exemplaire', $e->getReasons()[0]);
        }

        self::assertSame(0, $this->stockEnBase($produit), 'Le stock ne doit jamais devenir négatif.');
        self::assertSame('paid', $this->statutEnBase($premiere));
        self::assertSame('pending_payment', $this->statutEnBase($seconde));
        self::assertEmailCount(1);
    }

    public function testUneErreurPendantLaTransactionAnnuleToutEtNEnvoieAucunEmail(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]]);
        $commandeId = $commande->getId()->toBinary();
        $produitId = $produit->getId()->toBinary();
        // Écouteur tardif qui échoue après la décrémentation et la mise en file de l'email.
        self::getContainer()->get(EventDispatcherInterface::class)->addListener(
            'workflow.order_process.completed.pay',
            static function (): never {
                throw new \RuntimeException('Panne simulée');
            },
            -100,
        );

        try {
            $this->processeur->pay($commande);
            self::fail('L\'erreur doit être propagée.');
        } catch (\RuntimeException $e) {
            self::assertSame('Panne simulée', $e->getMessage());
        }
        // La file doit avoir été vidée : un envoi de fin de requête ne doit rien produire.
        self::getContainer()->get(OrderConfirmationMailer::class)->sendScheduled();

        $connexion = self::getContainer()->get(Connection::class);
        self::assertSame('pending_payment', $connexion->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commandeId]));
        self::assertSame(5, (int) $connexion->fetchOne('SELECT stock FROM product WHERE id = ?', [$produitId]), 'Le stock doit être revenu en arrière.');
        self::assertEmailCount(0, message: 'Aucun email pour un paiement annulé.');
    }

    public function testUnePanneDuTransportLaisseLaCommandePayeeEtJournaliseLErreur(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 1]]);

        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(
            self::anything(),
            self::callback(static fn (array $contexte): bool => $contexte['reference'] === $commande->getReference()),
        );
        $courrier = new OrderConfirmationMailer($mailer, $logger, 'boutique@example.test');
        // Abonné supplémentaire branché sur ce courrier défaillant ; l'abonné du conteneur décrémente aussi (stock 5, quantité 1).
        self::getContainer()->get(EventDispatcherInterface::class)->addSubscriber(new OrderPaidSubscriber($courrier));
        $processeur = new PaymentProcessor(
            $this->em(),
            self::getContainer()->get('state_machine.order_process'),
            new ProductStockLocker($this->em()),
            $courrier,
        );

        $processeur->pay($commande);

        self::assertSame('paid', $this->statutEnBase($commande), 'Une panne d\'email ne doit pas annuler le paiement.');
    }

    // --- abandon() -----------------------------------------------------------------------------

    public function testAbandonAnnuleLaCommandeSansToucherAuStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]]);

        $this->processeur->abandon($commande);

        self::assertSame(OrderStatus::Cancelled, $commande->getStatus());
        self::assertSame('cancelled', $this->statutEnBase($commande));
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertEmailCount(0);
    }

    public function testAbandonEstRefuseSiLaCommandeEstDejaPayee(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]]);
        $this->processeur->pay($commande);

        try {
            $this->processeur->abandon($commande);
            self::fail('L\'abandon aurait dû être refusé.');
        } catch (PaymentRefusedException) {
            self::assertSame('paid', $this->statutEnBase($commande));
            self::assertSame(3, $this->stockEnBase($produit));
        }
    }

    // --- refund() ------------------------------------------------------------------------------

    public function testRemboursementDepuisPayeeRemetLeStockEnPlace(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]]);
        $this->processeur->pay($commande);

        $this->processeur->refund($commande);

        self::assertSame('refunded', $this->statutEnBase($commande));
        self::assertSame(5, $this->stockEnBase($produit), 'Le stock doit revenir à sa valeur d\'avant paiement.');
    }

    public function testRemboursementDepuisExpedieeNeRemetPasLeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]]);
        $this->processeur->pay($commande);
        $workflow = self::getContainer()->get('state_machine.order_process');
        \assert($workflow instanceof WorkflowInterface);
        $workflow->apply($commande, 'ship');
        $this->em()->flush();

        $this->processeur->refund($commande);

        self::assertSame('refunded', $this->statutEnBase($commande));
        self::assertSame(3, $this->stockEnBase($produit), 'Une commande expédiée remboursée ne remet pas le stock automatiquement.');
    }

    public function testRemboursementIgnoreUneLigneSansProduit(): void
    {
        $present = ProductFactory::createOne(['stock' => 5]);
        $disparu = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$present, 1], [$disparu, 1]]);
        $this->processeur->pay($commande);
        $this->orphelin($commande, 1);
        $commande = $this->em()->find(Order::class, $commande->getId());
        \assert($commande instanceof Order);

        $this->processeur->refund($commande);

        self::assertSame('refunded', $this->statutEnBase($commande));
        self::assertSame(5, $this->stockEnBase($present));
    }

    /** @return iterable<string, array{list<string>}> */
    public static function transitionsVersUnStatutNonRemboursable(): iterable
    {
        yield 'en attente de paiement' => [[]];
        yield 'annulée' => [['cancel']];
        yield 'déjà remboursée' => [['pay', 'refund']];
    }

    /** @param list<string> $transitions */
    #[\PHPUnit\Framework\Attributes\DataProvider('transitionsVersUnStatutNonRemboursable')]
    public function testRemboursementRefuseDepuisUnAutreStatut(array $transitions): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]], $transitions);
        $statutAvant = $this->statutEnBase($commande);
        $stockAvant = $this->stockEnBase($produit);

        try {
            $this->processeur->refund($commande);
            self::fail('Le remboursement aurait dû être refusé.');
        } catch (PaymentRefusedException $e) {
            self::assertStringContainsString('ne peut pas être remboursée', $e->getReasons()[0]);
        }

        self::assertSame($statutAvant, $this->statutEnBase($commande));
        self::assertSame($stockAvant, $this->stockEnBase($produit));
    }

    // --- Envoi de l'email et transaction englobante (fixtures) ----------------------------------

    public function testAucunEmailNEstEnvoyeTantQuUneTransactionEnglobanteEstActive(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]]);
        $connexion = $this->em()->getConnection();

        $connexion->beginTransaction();
        try {
            $this->processeur->pay($commande);
            self::assertEmailCount(0, message: 'Le commit réel n\'a pas eu lieu : l\'email doit rester en attente.');
            self::assertSame(OrderStatus::Paid, $commande->getStatus());
        } finally {
            $connexion->rollBack();
        }
    }

    public function testLEmailEnAttenteEstEnvoyeParSendScheduledApresLeCommit(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 1]]);
        $connexion = $this->em()->getConnection();

        $connexion->beginTransaction();
        $this->processeur->pay($commande);
        self::assertEmailCount(0);
        $connexion->commit();

        self::getContainer()->get(OrderConfirmationMailer::class)->sendScheduled();

        self::assertEmailCount(1, message: 'Après le commit, l\'envoi différé doit produire exactement un email.');
        $message = self::getMailerMessage();
        self::assertNotNull($message);
        self::assertEmailHeaderSame($message, 'subject', 'Confirmation de votre commande '.$commande->getReference());
        self::assertSame('paid', $this->statutEnBase($commande));
    }

    public function testSendScheduledNEnvoieRienDeuxFois(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $connexion = $this->em()->getConnection();
        $connexion->beginTransaction();
        $this->processeur->pay($commande);
        $connexion->commit();
        $mailer = self::getContainer()->get(OrderConfirmationMailer::class);

        $mailer->sendScheduled();
        $mailer->sendScheduled();

        self::assertEmailCount(1, message: 'La file doit être vidée après le premier envoi.');
    }
}
