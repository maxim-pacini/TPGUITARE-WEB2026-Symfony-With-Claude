<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Payment\PaymentProcessor;
use App\Service\Order\OrderCreator;
use App\Service\Order\OrderLine;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Outils de tests pour fabriquer des commandes sans forcer leur statut :
 * création par `OrderCreator`, puis transitions du workflow `order_process`.
 *
 * À utiliser dans un KernelTestCase ou un WebTestCase (kernel démarré).
 */
trait CreeCommandes
{
    /**
     * @param list<array{0: Product, 1: int}> $lignes      couples [produit, quantité]
     * @param list<string>                    $transitions transitions appliquées après `checkout`
     */
    private function creerCommande(User $client, array $lignes, array $transitions = []): Order
    {
        $commande = self::getContainer()->get(OrderCreator::class)->create(
            $client,
            array_map(static fn (array $l): OrderLine => new OrderLine($l[0], $l[1]), $lignes),
        );

        if ([] !== $transitions) {
            $workflow = self::getContainer()->get('state_machine.order_process');
            \assert($workflow instanceof WorkflowInterface);
            foreach ($transitions as $transition) {
                // `pay` et `refund` ne passent que par le processeur (M2) ; les autres par le workflow.
                match ($transition) {
                    'pay' => self::getContainer()->get(PaymentProcessor::class)->pay($commande),
                    'refund' => self::getContainer()->get(PaymentProcessor::class)->refund($commande),
                    default => $workflow->apply($commande, $transition),
                };
            }
            self::getContainer()->get('doctrine.orm.entity_manager')->flush();
        }

        return $commande;
    }

    /**
     * Commande hors base (statut « panier »), pour les tests unitaires de l'entité.
     */
    private function nouvelleCommandeHorsBase(string $reference = 'CMD-2026-000001'): Order
    {
        return new Order(new User('client@example.test', 'Camille', 'Cliente'), $reference);
    }

    private function nouveauProduitHorsBase(string $nom = 'Médiators', int $prixEnCentimes = 590, ?string $image = null): Product
    {
        $produit = new Product($nom, $prixEnCentimes, new Category());
        $produit->setImageFilename($image);

        return $produit;
    }
}
