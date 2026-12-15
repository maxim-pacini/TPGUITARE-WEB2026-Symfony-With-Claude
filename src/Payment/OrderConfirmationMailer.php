<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Email de confirmation de paiement (envoi synchrone, capturé par Mailpit en dev).
 *
 * Les commandes payées sont mises en file avec {@see self::schedule()} et l'email ne part qu'après le commit :
 * explicitement par {@see PaymentProcessor::pay()} une fois la transaction validée. Seule exception : un appel
 * dans une transaction englobante (fixtures), où l'envoi attend la fin de la commande console si elle réussit.
 * Il n'y a plus d'envoi sur `kernel.terminate` : `pay` ne passe que par le processeur (M2), qui envoie lui-même.
 * Un rollback n'envoie rien ({@see self::discardScheduled()}).
 * Une erreur d'envoi est journalisée et n'annule jamais le paiement.
 */
final class OrderConfirmationMailer implements EventSubscriberInterface
{
    /** @var list<Order> */
    private array $scheduled = [];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.mail_from%')]
        private readonly string $from,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ConsoleEvents::TERMINATE => 'onConsoleTerminate',
        ];
    }

    public function onConsoleTerminate(ConsoleTerminateEvent $event): void
    {
        // Une commande en échec (fixtures annulées par un rollback) n'envoie rien.
        if (0 === $event->getExitCode()) {
            $this->sendScheduled();
        } else {
            $this->discardScheduled();
        }
    }

    public function discardScheduled(): void
    {
        $this->scheduled = [];
    }

    public function schedule(Order $order): void
    {
        $this->scheduled[] = $order;
    }

    /**
     * À appeler une fois la transaction de paiement validée.
     */
    public function sendScheduled(): void
    {
        $orders = $this->scheduled;
        $this->scheduled = [];

        foreach ($orders as $order) {
            $this->send($order);
        }
    }

    /**
     * Ne lève jamais d'exception : le paiement est déjà acquis.
     */
    public function send(Order $order): void
    {
        try {
            $customer = $order->getCustomer();
            $email = (new TemplatedEmail())
                ->from($this->from)
                ->to(new Address($customer->getEmail(), $customer->getFullName()))
                ->subject(\sprintf('Confirmation de votre commande %s', $order->getReference()))
                ->htmlTemplate('email/order_confirmation.html.twig')
                ->textTemplate('email/order_confirmation.txt.twig')
                ->context(['order' => $order]);

            $this->mailer->send($email);
        } catch (\Throwable $e) {
            $this->logger->error('Échec de l\'envoi de l\'email de confirmation de la commande {reference} : {message}', [
                'reference' => $order->getReference(),
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }
}
