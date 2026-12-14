<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Ligne de commande : archive immuable (snapshot) du produit au moment de l'achat.
 */
#[ORM\Entity]
#[ORM\Table(name: 'order_item')]
#[ORM\UniqueConstraint(name: 'uniq_order_item_order_product', columns: ['order_id', 'product_id'])]
class OrderItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private readonly Order $order;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Product $product;

    #[ORM\Column(length: 255)]
    private readonly string $productName;

    #[ORM\Column(length: 255, nullable: true)]
    private readonly ?string $productImage;

    #[ORM\Column(options: ['unsigned' => true])]
    private readonly int $unitPriceInCents;

    #[ORM\Column(options: ['unsigned' => true])]
    private readonly int $quantity;

    /**
     * @internal Construit uniquement par {@see Order::addItem()}.
     */
    public function __construct(Order $order, Product $product, int $quantity)
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité doit être supérieure ou égale à 1.');
        }

        $this->order = $order;
        $this->product = $product;
        $this->productName = $product->getName();
        $this->productImage = $product->getImageFilename();
        $this->unitPriceInCents = $product->getPriceInCents();
        $this->quantity = $quantity;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getProductImage(): ?string
    {
        return $this->productImage;
    }

    public function getUnitPriceInCents(): int
    {
        return $this->unitPriceInCents;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getLineTotalInCents(): int
    {
        return $this->unitPriceInCents * $this->quantity;
    }
}
