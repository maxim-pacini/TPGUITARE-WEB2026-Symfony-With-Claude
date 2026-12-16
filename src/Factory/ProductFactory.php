<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use App\Enum\ProductCondition;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Montants en centimes (int) : jamais de float.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    /** Marques fictives uniquement (aucune marque réelle). */
    public const array MARQUES_FICTIVES = ['Marlowe', 'Valcourt', 'Brisemont', 'Ostinato', 'Fabrelli', 'Sonoris'];

    public static function class(): string
    {
        return Product::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'name' => 'Produit '.self::faker()->unique()->numberBetween(1, 99999),
            'description' => self::faker()->sentence(12),
            'priceInCents' => self::faker()->numberBetween(300, 250000),
            'stock' => self::faker()->numberBetween(0, 20),
            'category' => CategoryFactory::new(),
            'brand' => self::faker()->randomElement(self::MARQUES_FICTIVES),
            'condition' => ProductCondition::New,
            'leftHanded' => false,
            'manufactureYear' => null,
            'stringCount' => null,
            'imageFilename' => null,
        ];
    }

    public function enRupture(): static
    {
        return $this->with(['stock' => 0]);
    }

    public function occasion(): static
    {
        return $this->with(['condition' => ProductCondition::Used]);
    }

    /** L'année est obligatoire pour un instrument vintage. */
    public function vintage(int $annee): static
    {
        return $this->with(['condition' => ProductCondition::Vintage, 'manufactureYear' => $annee]);
    }

    public function gaucher(): static
    {
        return $this->with(['leftHanded' => true]);
    }
}
