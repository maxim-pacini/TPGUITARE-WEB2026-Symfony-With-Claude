<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\OrderItem;
use App\Tests\Support\CreeCommandes;
use PHPUnit\Framework\TestCase;

final class OrderItemTest extends TestCase
{
    use CreeCommandes;

    public function testLeSnapshotCopieNomImageEtPrix(): void
    {
        $produit = $this->nouveauProduitHorsBase('Câble jack 6 m', 1299, 'cable.jpg');
        $ligne = new OrderItem($this->nouvelleCommandeHorsBase(), $produit, 3);

        self::assertSame('Câble jack 6 m', $ligne->getProductName());
        self::assertSame('cable.jpg', $ligne->getProductImage());
        self::assertSame(1299, $ligne->getUnitPriceInCents());
        self::assertSame(3, $ligne->getQuantity());
    }

    public function testLeSnapshotResteFigeQuandLeProduitChange(): void
    {
        $produit = $this->nouveauProduitHorsBase('Ancien nom', 1000, 'ancienne.jpg');
        $ligne = new OrderItem($this->nouvelleCommandeHorsBase(), $produit, 2);

        $produit->setName('Nouveau nom')->setPriceInCents(9999)->setImageFilename('nouvelle.jpg');

        self::assertSame('Ancien nom', $ligne->getProductName(), 'Le nom doit rester celui de l\'achat.');
        self::assertSame(1000, $ligne->getUnitPriceInCents(), 'Le prix doit rester celui de l\'achat.');
        self::assertSame('ancienne.jpg', $ligne->getProductImage(), 'L\'image doit rester celle de l\'achat.');
        self::assertSame(2000, $ligne->getLineTotalInCents(), 'Le total de ligne ne doit pas suivre le nouveau prix.');
    }

    public function testTotalDeLigneEnCentimesEntiers(): void
    {
        $ligne = new OrderItem($this->nouvelleCommandeHorsBase(), $this->nouveauProduitHorsBase('X', 1999), 3);

        self::assertSame(5997, $ligne->getLineTotalInCents(), '3 x 19,99 EUR = 59,97 EUR, sans arrondi flottant.');
        self::assertIsInt($ligne->getLineTotalInCents());
    }

    public function testImageNulleEstConservee(): void
    {
        $ligne = new OrderItem($this->nouvelleCommandeHorsBase(), $this->nouveauProduitHorsBase('X', 100, null), 1);

        self::assertNull($ligne->getProductImage());
    }

    public function testQuantiteInferieureAUnEstRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderItem($this->nouvelleCommandeHorsBase(), $this->nouveauProduitHorsBase(), 0);
    }
}
