<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\PriceExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function montants(): iterable
    {
        $nbsp = "\u{00A0}";
        $fine = "\u{202F}";

        yield '0 centime' => [0, "0,00{$nbsp}€"];
        yield '5 centimes' => [5, "0,05{$nbsp}€"];
        yield '99 centimes' => [99, "0,99{$nbsp}€"];
        yield '1 euro pile' => [100, "1,00{$nbsp}€"];
        yield '19,99 euros' => [1999, "19,99{$nbsp}€"];
        yield 'milliers' => [123456, "1{$fine}234,56{$nbsp}€"];
        yield 'millions' => [100000000, "1{$fine}000{$fine}000,00{$nbsp}€"];
        yield 'négatif' => [-1999, "-19,99{$nbsp}€"];
    }

    #[DataProvider('montants')]
    public function testFormatageDuMontantEnCentimes(int $centimes, string $attendu): void
    {
        self::assertSame($attendu, (new PriceExtension())->formatPrice($centimes), "Le montant $centimes centimes est mal formaté.");
    }
}
