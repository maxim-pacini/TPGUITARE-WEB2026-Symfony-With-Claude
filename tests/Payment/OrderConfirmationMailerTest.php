<?php

declare(strict_types=1);

namespace App\Tests\Payment;

use App\Payment\OrderConfirmationMailer;
use App\Tests\Support\CreeCommandes;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;

final class OrderConfirmationMailerTest extends TestCase
{
    use CreeCommandes;

    public function testLAbonnementCibleLaFinDeCommandeSeulement(): void
    {
        $evenements = OrderConfirmationMailer::getSubscribedEvents();

        self::assertArrayNotHasKey(KernelEvents::TERMINATE, $evenements, 'Plus d\'envoi en fin de requête (M2).');
        self::assertArrayHasKey(ConsoleEvents::TERMINATE, $evenements);
    }

    public function testSendScheduledEnvoieUnEmailParCommandeEtVideLaFile(): void
    {
        $envoyes = [];
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function ($message) use (&$envoyes): void {
            $envoyes[] = $message;
        });
        $courrier = new OrderConfirmationMailer($mailer, $this->createStub(LoggerInterface::class), 'boutique@example.test');
        $courrier->schedule($this->nouvelleCommandeHorsBase('CMD-2026-000001'));
        $courrier->schedule($this->nouvelleCommandeHorsBase('CMD-2026-000002'));

        $courrier->sendScheduled();
        $courrier->sendScheduled();

        self::assertCount(2, $envoyes, 'Chaque commande en file envoie un email, et un second appel n\'en renvoie aucun.');
        self::assertInstanceOf(TemplatedEmail::class, $envoyes[0]);
        self::assertStringContainsString('CMD-2026-000001', (string) $envoyes[0]->getSubject());
        self::assertStringContainsString('CMD-2026-000002', (string) $envoyes[1]->getSubject());
    }

    public function testLeSujetLExpediteurEtLeDestinataireSontCorrects(): void
    {
        $message = null;
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function ($m) use (&$message): void {
            $message = $m;
        });
        $courrier = new OrderConfirmationMailer($mailer, $this->createStub(LoggerInterface::class), 'expediteur@example.test');

        $courrier->send($this->nouvelleCommandeHorsBase('CMD-2026-000042'));

        self::assertInstanceOf(TemplatedEmail::class, $message);
        self::assertSame('expediteur@example.test', $message->getFrom()[0]->getAddress());
        self::assertSame('client@example.test', $message->getTo()[0]->getAddress());
        self::assertSame('Confirmation de votre commande CMD-2026-000042', $message->getSubject());
    }

    public function testDiscardScheduledVideLaFileSansEnvoi(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $courrier = new OrderConfirmationMailer($mailer, $this->createStub(LoggerInterface::class), 'boutique@example.test');
        $courrier->schedule($this->nouvelleCommandeHorsBase());

        $courrier->discardScheduled();
        $courrier->sendScheduled();
    }

    public function testFinDeCommandeReussieEnvoieLaFile(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send');
        $courrier = new OrderConfirmationMailer($mailer, $this->createStub(LoggerInterface::class), 'boutique@example.test');
        $courrier->schedule($this->nouvelleCommandeHorsBase());

        $courrier->onConsoleTerminate($this->evenementConsole(Command::SUCCESS));
        $courrier->onConsoleTerminate($this->evenementConsole(Command::SUCCESS));
    }

    public function testFinDeCommandeEnEchecVideLaFileSansEnvoyer(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $courrier = new OrderConfirmationMailer($mailer, $this->createStub(LoggerInterface::class), 'boutique@example.test');
        $courrier->schedule($this->nouvelleCommandeHorsBase());

        $courrier->onConsoleTerminate($this->evenementConsole(Command::FAILURE));
        // La file est vide : une fin de requête ultérieure n'envoie rien non plus.
        $courrier->sendScheduled();
    }

    public function testUneErreurDEnvoiEstJournaliseeSansLeverDException(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(
            self::stringContains('Échec de l\'envoi'),
            self::callback(static fn (array $contexte): bool => 'CMD-2026-000007' === $contexte['reference'] && 'SMTP indisponible' === $contexte['message']),
        );
        $courrier = new OrderConfirmationMailer($mailer, $logger, 'boutique@example.test');
        $courrier->schedule($this->nouvelleCommandeHorsBase('CMD-2026-000007'));

        $courrier->sendScheduled();
    }

    private function evenementConsole(int $codeDeSortie): ConsoleTerminateEvent
    {
        return new ConsoleTerminateEvent(new Command('test:payment'), new ArrayInput([]), new NullOutput(), $codeDeSortie);
    }
}
