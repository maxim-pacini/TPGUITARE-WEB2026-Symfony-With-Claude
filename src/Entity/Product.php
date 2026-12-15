<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ProductCondition;
use App\Exception\InsufficientStockException;
use App\Repository\ProductRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
#[ORM\Index(name: 'idx_product_brand', columns: ['brand'])]
#[ORM\HasLifecycleCallbacks]
#[Vich\Uploadable]
class Product
{
    /** Prix maximal : 40 000 € ; × 999 (quantité max du panier) reste sous la capacité d'un `INT UNSIGNED` (4 294 967 295). */
    public const int MAX_PRICE_IN_CENTS = 4_000_000;

    /** Stock maximal d'un produit. */
    public const int MAX_STOCK = 100_000;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(options: ['unsigned' => true])]
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(value: self::MAX_PRICE_IN_CENTS, message: 'Le prix ne peut pas dépasser 40 000 €.')]
    private int $priceInCents;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(value: self::MAX_STOCK, message: 'Le stock ne peut pas dépasser 100 000.')]
    private int $stock = 0;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Category $category;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $brand = null;

    #[ORM\Column(type: 'smallint', nullable: true, options: ['unsigned' => true])]
    #[Assert\Range(min: 1800)]
    private ?int $manufactureYear = null;

    // Colonne « product_condition » : CONDITION est un mot réservé MariaDB.
    #[ORM\Column(name: 'product_condition', length: 20, enumType: ProductCondition::class, options: ['default' => 'new'])]
    private ProductCondition $condition = ProductCondition::New;

    #[ORM\Column(options: ['default' => false])]
    private bool $leftHanded = false;

    #[ORM\Column(type: 'smallint', nullable: true, options: ['unsigned' => true])]
    #[Assert\Range(min: 4, max: 12)]
    private ?int $stringCount = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(
        maxSize: '5M',
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
        maxWidth: 6000,
        maxHeight: 6000,
        maxPixels: 24_000_000,
        detectCorrupted: true,
        maxSizeMessage: 'Le fichier est trop volumineux ({{ size }} {{ suffix }}). La taille maximale autorisée est {{ limit }} {{ suffix }}.',
        mimeTypesMessage: 'Format d\'image non autorisé : JPEG, PNG ou WebP uniquement.',
        maxWidthMessage: 'L\'image est trop large ({{ width }} px) : {{ max_width }} px maximum.',
        maxHeightMessage: 'L\'image est trop haute ({{ height }} px) : {{ max_height }} px maximum.',
        maxPixelsMessage: 'L\'image contient trop de pixels ({{ pixels }}) : {{ max_pixels }} maximum.',
        corruptedMessage: 'Le fichier image est corrompu ou illisible.',
    )]
    private ?File $imageFile = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $name, int $priceInCents, Category $category)
    {
        $this->id = Uuid::v7();
        $this->name = $name;
        $this->priceInCents = $priceInCents;
        $this->category = $category;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPriceInCents(): int
    {
        return $this->priceInCents;
    }

    public function setPriceInCents(int $priceInCents): static
    {
        $this->priceInCents = $priceInCents;

        return $this;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    public function setStock(int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    /**
     * @throws InsufficientStockException si le stock disponible est insuffisant
     */
    public function decreaseStock(int $quantity): static
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à retirer doit être supérieure ou égale à 1.');
        }
        if ($quantity > $this->stock) {
            throw new InsufficientStockException(\sprintf('Stock insuffisant pour "%s" : %d demandé(s), %d disponible(s).', $this->name, $quantity, $this->stock));
        }

        $this->stock -= $quantity;

        return $this;
    }

    public function increaseStock(int $quantity): static
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à ajouter doit être supérieure ou égale à 1.');
        }

        $this->stock += $quantity;

        return $this;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function setCategory(Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getBrand(): ?string
    {
        return $this->brand;
    }

    public function setBrand(?string $brand): static
    {
        $brand = null === $brand ? null : trim($brand);
        $this->brand = '' === $brand ? null : $brand;

        return $this;
    }

    public function getManufactureYear(): ?int
    {
        return $this->manufactureYear;
    }

    public function setManufactureYear(?int $manufactureYear): static
    {
        $this->manufactureYear = $manufactureYear;

        return $this;
    }

    public function getCondition(): ProductCondition
    {
        return $this->condition;
    }

    public function setCondition(ProductCondition $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function isLeftHanded(): bool
    {
        return $this->leftHanded;
    }

    public function setLeftHanded(bool $leftHanded): static
    {
        $this->leftHanded = $leftHanded;

        return $this;
    }

    public function getStringCount(): ?int
    {
        return $this->stringCount;
    }

    public function setStringCount(?int $stringCount): static
    {
        $this->stringCount = $stringCount;

        return $this;
    }

    #[Assert\Callback]
    public function validateManufactureYear(ExecutionContextInterface $context): void
    {
        $currentYear = (int) (new \DateTimeImmutable())->format('Y');

        if (null !== $this->manufactureYear && $this->manufactureYear > $currentYear) {
            $context->buildViolation("L'année de fabrication ne peut pas être postérieure à l'année en cours.")
                ->atPath('manufactureYear')
                ->addViolation();
        }

        if (ProductCondition::Vintage === $this->condition && null === $this->manufactureYear) {
            $context->buildViolation("L'année de fabrication est obligatoire pour un instrument vintage.")
                ->atPath('manufactureYear')
                ->addViolation();
        }
    }

    public function getImageFilename(): ?string
    {
        return $this->imageFilename;
    }

    public function setImageFilename(?string $imageFilename): static
    {
        $this->imageFilename = $imageFilename;

        return $this;
    }

    public function getImageFile(): ?File
    {
        return $this->imageFile;
    }

    public function setImageFile(?File $imageFile): static
    {
        $this->imageFile = $imageFile;

        if (null !== $imageFile) {
            // Exigé par Vich : modifier un champ mappé pour déclencher le flush Doctrine.
            $this->updatedAt = new \DateTimeImmutable();
        }

        return $this;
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

    public function __toString(): string
    {
        return $this->name;
    }
}
