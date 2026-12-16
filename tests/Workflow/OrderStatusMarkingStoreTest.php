<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Workflow\OrderStatusMarkingStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Marking;

final class OrderStatusMarkingStoreTest extends TestCase
{
    private OrderStatusMarkingStore $store;

    protected function setUp(): void
    {
        $this->store = new OrderStatusMarkingStore();
    }

    private function commande(): Order
    {
        return new Order(new User('a@example.test', 'A', 'B'), 'CMD-2026-000001');
    }

    public function testLectureRenvoieLaPlaceCorrespondantAuStatut(): void
    {
        $marking = $this->store->getMarking($this->commande());

        self::assertSame(['cart' => 1], $marking->getPlaces(), 'Une commande neuve doit être à la place « cart ».');
    }

    public function testEcritureModifieLeStatutSansSetter(): void
    {
        $commande = $this->commande();

        $this->store->setMarking($commande, new Marking(['paid' => 1]));

        self::assertSame(OrderStatus::Paid, $commande->getStatus(), 'Le marking store doit écrire le statut.');
        self::assertSame(['paid' => 1], $this->store->getMarking($commande)->getPlaces(), 'La lecture doit refléter l\'écriture.');
    }

    public function testLeSujetDoitEtreUneCommandeEnLecture(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store->getMarking(new \stdClass());
    }

    public function testLeSujetDoitEtreUneCommandeEnEcriture(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store->setMarking(new \stdClass(), new Marking(['paid' => 1]));
    }

    public function testAucunePlaceEstRefusee(): void
    {
        $commande = $this->commande();

        try {
            $this->store->setMarking($commande, new Marking([]));
            self::fail('Un marquage sans place doit être refusé.');
        } catch (\InvalidArgumentException) {
            self::assertSame(OrderStatus::Cart, $commande->getStatus(), 'Le statut ne doit pas changer après un refus.');
        }
    }

    public function testDeuxPlacesSontRefusees(): void
    {
        $commande = $this->commande();

        try {
            $this->store->setMarking($commande, new Marking(['paid' => 1, 'shipped' => 1]));
            self::fail('Un marquage à deux places doit être refusé.');
        } catch (\InvalidArgumentException) {
            self::assertSame(OrderStatus::Cart, $commande->getStatus(), 'Le statut ne doit pas changer après un refus.');
        }
    }

    public function testPlaceInconnueEstRefusee(): void
    {
        $commande = $this->commande();

        try {
            $this->store->setMarking($commande, new Marking(['inconnue' => 1]));
            self::fail('Une place inconnue doit être refusée.');
        } catch (\ValueError) {
            self::assertSame(OrderStatus::Cart, $commande->getStatus(), 'Le statut ne doit pas changer après un refus.');
        }
    }
}
