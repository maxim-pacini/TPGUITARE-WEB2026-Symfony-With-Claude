<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Formatage des montants stockés en centimes (int), sans jamais passer par un float.
 */
final class PriceExtension
{
    /**
     * 1999 => « 19,99 € » ; 123456 => « 1 234,56 € » (espaces insécables).
     */
    #[AsTwigFilter('price')]
    public function formatPrice(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $euros = intdiv($abs, 100);
        $remainder = $abs % 100;

        // number_format ne reçoit qu'un entier : aucun arrondi flottant.
        return \sprintf("%s%s,%02d\u{00A0}€", $sign, number_format($euros, 0, '', "\u{202F}"), $remainder);
    }
}
