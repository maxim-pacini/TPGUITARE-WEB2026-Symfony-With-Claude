<?php

declare(strict_types=1);

namespace App\Tests\Service\Order;

use App\Service\Order\OrderLine;
use App\Tests\Support\CreeCommandes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderLineTest extends TestCase
{
    use CreeCommandes;

    public function testLigneValideExposeProduitEtQuantite(): void
    {
        $produit = $this->nouveauProduitHorsBase();
        $ligne = new OrderLine($produit, 2);

        self::assertSame($produit, $ligne->product);
        self::assertSame(2, $ligne->quantity);
    }

    /** @return iterable<string, array{int}> */
    public static function quantitesInvalides(): iterable
    {
        yield 'zéro' => [0];
        yield 'négative' => [-3];
    }

    #[DataProvider('quantitesInvalides')]
    public function testQuantiteInferieureAUnEstRefusee(int $quantite): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderLine($this->nouveauProduitHorsBase(), $quantite);
    }
}
