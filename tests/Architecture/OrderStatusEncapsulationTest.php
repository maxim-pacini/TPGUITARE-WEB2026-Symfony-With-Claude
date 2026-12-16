<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Entity\Order;
use PHPUnit\Framework\TestCase;

/**
 * Le statut d'une commande ne peut être écrit que par le workflow (CLAUDE.md §4.3).
 */
final class OrderStatusEncapsulationTest extends TestCase
{
    public function testOrderNAPasDeSetStatusPublic(): void
    {
        foreach (['setStatus', 'setState', 'setMarking'] as $nom) {
            self::assertFalse(method_exists(Order::class, $nom) && (new \ReflectionMethod(Order::class, $nom))->isPublic(), \sprintf('Order ne doit pas exposer « %s() ».', $nom));
        }
    }

    public function testLaProprieteStatusNEstPasPublique(): void
    {
        $propriete = new \ReflectionProperty(Order::class, 'status');

        self::assertTrue($propriete->isPrivate(), 'La propriété « status » doit être privée (écrite par le marking store).');
    }

    public function testAucuneMethodePubliqueDOrderNEcritLeStatut(): void
    {
        $noms = array_map(
            static fn (\ReflectionMethod $m): string => $m->getName(),
            (new \ReflectionClass(Order::class))->getMethods(\ReflectionMethod::IS_PUBLIC),
        );

        self::assertSame([], array_filter($noms, static fn (string $n): bool => 1 === preg_match('/^set(Status|State|Marking)/i', $n)), 'Aucun mutateur de statut ne doit être public.');
    }
}
