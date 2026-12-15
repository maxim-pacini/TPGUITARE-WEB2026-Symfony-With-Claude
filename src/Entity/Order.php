<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'customer_order')]
#[ORM\Index(name: 'idx_order_status', columns: ['status'])]
#[ORM\Index(name: 'idx_order_created_at', columns: ['created_at'])]
#[ORM\UniqueConstraint(name: 'uniq_order_reference', columns: ['reference'])]
#[ORM\HasLifecycleCallbacks]
class Order
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $customer;

    #[ORM\Column(length: 20)]
    private string $reference;

    /**
     * Modifié uniquement par le marking store du workflow `order_process` (aucun setter).
     */
    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Cart;

    #[ORM\Column(options: ['unsigned' => true])]
    private int $totalInCents = 0;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $items;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $customer, string $reference)
    {
        if (1 !== preg_match('/^CMD-\d{4}-\d{6,}$/', $reference)) {
            throw new \InvalidArgumentException(\sprintf('Référence de commande invalide : "%s".', $reference));
        }

        $this->id = Uuid::v7();
        $this->customer = $customer;
        $this->reference = $reference;
        $this->items = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCustomer(): User
    {
        return $this->customer;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    /**
     * Ajoute une ligne figée (snapshot) et recalcule le total.
     */
    public function addItem(Product $product, int $quantity): OrderItem
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('Une ligne ne peut être ajoutée qu\'à une commande au statut « panier ».');
        }

        foreach ($this->items as $existing) {
            if ($existing->getProduct() === $product) {
                throw new \LogicException(\sprintf('Le produit "%s" est déjà présent dans la commande.', $product->getName()));
            }
        }

        $item = new OrderItem($this, $product, $quantity);
        $this->items->add($item);
        $this->recalculateTotal();

        return $item;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    private function recalculateTotal(): void
    {
        $total = 0;
        foreach ($this->items as $item) {
            $total += $item->getLineTotalInCents();
        }
        $this->totalInCents = $total;
    }

    public function __toString(): string
    {
        return $this->reference;
    }
}
