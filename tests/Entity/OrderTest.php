<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Tests\Support\CreeCommandes;
use App\Workflow\OrderStatusMarkingStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;
use Symfony\Component\Workflow\Marking;

final class OrderTest extends TestCase
{
    use CreeCommandes;

    public function testUneCommandeNeuveEstAuStatutPanierEtVide(): void
    {
        $commande = $this->nouvelleCommandeHorsBase();

        self::assertSame(OrderStatus::Cart, $commande->getStatus());
        self::assertSame(0, $commande->getTotalInCents());
        self::assertCount(0, $commande->getItems());
        self::assertInstanceOf(UuidV7::class, $commande->getId(), 'L\'identifiant doit être un UUIDv7.');
        self::assertSame('CMD-2026-000001', $commande->getReference());
    }

    /** @return iterable<string, array{string}> */
    public static function referencesInvalides(): iterable
    {
        yield 'vide' => [''];
        yield 'sans année' => ['CMD-000001'];
        yield 'mauvais préfixe' => ['ORD-2026-000001'];
        yield 'numéro trop court' => ['CMD-2026-123'];
        yield 'espace parasite' => ['CMD-2026-000001 '];
    }

    #[DataProvider('referencesInvalides')]
    public function testReferenceInvalideEstRefusee(string $reference): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Order(new User('a@example.test', 'A', 'B'), $reference);
    }

    public function testLeTotalEstLaSommeDesLignesEnCentimes(): void
    {
        $commande = $this->nouvelleCommandeHorsBase();
        $commande->addItem($this->nouveauProduitHorsBase('A', 1999), 3);
        $commande->addItem($this->nouveauProduitHorsBase('B', 1), 7);

        self::assertSame(5997 + 7, $commande->getTotalInCents(), 'Total = 3 x 1999 + 7 x 1 centimes.');
        self::assertIsInt($commande->getTotalInCents());
        self::assertCount(2, $commande->getItems());
    }

    public function testAddItemFigeLeSnapshotMemeSiLeProduitChangeEnsuite(): void
    {
        $produit = $this->nouveauProduitHorsBase('Guitare', 100000, 'g.jpg');
        $commande = $this->nouvelleCommandeHorsBase();
        $ligne = $commande->addItem($produit, 1);

        $produit->setPriceInCents(1)->setName('Autre');

        self::assertSame('Guitare', $ligne->getProductName());
        self::assertSame(100000, $ligne->getUnitPriceInCents());
        self::assertSame(100000, $commande->getTotalInCents(), 'Le total ne doit pas être recalculé avec le nouveau prix.');
    }

    public function testProduitEnDoubleEstRefuse(): void
    {
        $produit = $this->nouveauProduitHorsBase();
        $commande = $this->nouvelleCommandeHorsBase();
        $commande->addItem($produit, 1);

        $this->expectException(\LogicException::class);
        $commande->addItem($produit, 2);
    }

    public function testQuantiteInferieureAUnEstRefuseeEtLeTotalResteInchange(): void
    {
        $commande = $this->nouvelleCommandeHorsBase();

        try {
            $commande->addItem($this->nouveauProduitHorsBase(), 0);
            self::fail('Une quantité nulle doit être refusée.');
        } catch (\InvalidArgumentException) {
            self::assertCount(0, $commande->getItems(), 'Aucune ligne ne doit être ajoutée.');
            self::assertSame(0, $commande->getTotalInCents());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function statutsHorsPanier(): iterable
    {
        foreach (OrderStatus::cases() as $statut) {
            if (OrderStatus::Cart !== $statut) {
                yield $statut->value => [$statut->value];
            }
        }
    }

    #[DataProvider('statutsHorsPanier')]
    public function testAddItemEstRefuseHorsStatutPanier(string $statut): void
    {
        $commande = $this->nouvelleCommandeHorsBase();
        $commande->addItem($this->nouveauProduitHorsBase('Déjà là', 500), 1);
        (new OrderStatusMarkingStore())->setMarking($commande, new Marking([$statut => 1]));

        try {
            $commande->addItem($this->nouveauProduitHorsBase('Trop tard', 700), 1);
            self::fail('Une ligne ne doit pas pouvoir être ajoutée hors statut « panier ».');
        } catch (\LogicException) {
            self::assertCount(1, $commande->getItems());
            self::assertSame(500, $commande->getTotalInCents(), 'Le total ne doit pas bouger.');
        }
    }
}
