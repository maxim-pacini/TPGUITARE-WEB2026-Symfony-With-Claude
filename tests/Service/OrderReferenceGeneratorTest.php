<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\OrderReferenceGenerator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderReferenceGeneratorTest extends KernelTestCase
{
    use ResetDatabase;

    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection = self::getContainer()->get(Connection::class);
    }

    private function dansTransaction(callable $action): mixed
    {
        $this->connection->beginTransaction();
        try {
            $resultat = $action();
            $this->connection->commit();

            return $resultat;
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }
    }

    /**
     * @return array{0: OrderReferenceGenerator, 1: MockClock}
     */
    private function generateur(string $date = '2026-06-15 10:00:00'): array
    {
        $horloge = new MockClock($date);

        return [new OrderReferenceGenerator($this->connection, $horloge), $horloge];
    }

    public function testFormatEtPremierNumero(): void
    {
        [$generateur] = $this->generateur();

        $reference = $this->dansTransaction(static fn (): string => $generateur->next());

        self::assertMatchesRegularExpression('/^CMD-\d{4}-\d{6}$/', $reference);
        self::assertSame('CMD-2026-000001', $reference, 'Le premier numéro de l\'année doit être 000001.');
    }

    public function testLesNumerosSIncrementent(): void
    {
        [$generateur] = $this->generateur();

        $references = $this->dansTransaction(static fn (): array => [$generateur->next(), $generateur->next(), $generateur->next()]);

        self::assertSame(['CMD-2026-000001', 'CMD-2026-000002', 'CMD-2026-000003'], $references);
    }

    public function testLaNumerotationRepartATrenteEtUnAChaqueAnnee(): void
    {
        [$generateur, $horloge] = $this->generateur('2026-12-31 23:59:59');

        $this->dansTransaction(static function () use ($generateur): void {
            $generateur->next();
            $generateur->next();
        });
        $horloge->modify('2027-01-01 00:00:01');
        $nouvelle = $this->dansTransaction(static fn (): string => $generateur->next());
        $horloge->modify('2026-12-31 12:00:00');
        $ancienne = $this->dansTransaction(static fn (): string => $generateur->next());

        self::assertSame('CMD-2027-000001', $nouvelle, 'Le compteur doit repartir à 1 en 2027.');
        self::assertSame('CMD-2026-000003', $ancienne, 'Le compteur de 2026 doit continuer indépendamment.');
    }

    public function testHorsTransactionLeveUneLogicException(): void
    {
        [$generateur] = $this->generateur();

        // Sans transaction ouverte (hors de toute enveloppe de test), l'appel doit être refusé.
        if ($this->connection->isTransactionActive()) {
            self::markTestSkipped('Une transaction englobante est déjà ouverte : cas non testable.');
        }

        $this->expectException(\LogicException::class);
        $generateur->next();
    }

    public function testRollbackNeConsommePasLeNumero(): void
    {
        [$generateur] = $this->generateur();

        try {
            $this->dansTransaction(static function () use ($generateur): void {
                $generateur->next();
                throw new \RuntimeException('échec simulé');
            });
            self::fail('L\'exception aurait dû remonter.');
        } catch (\RuntimeException) {
        }

        $reference = $this->dansTransaction(static fn (): string => $generateur->next());

        self::assertSame('CMD-2026-000001', $reference, 'Un rollback ne doit pas consommer de numéro.');
    }
}
