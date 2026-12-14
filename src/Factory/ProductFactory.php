<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Montants en centimes (int) : jamais de float.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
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
            'imageFilename' => null,
        ];
    }

    public function enRupture(): static
    {
        return $this->with(['stock' => 0]);
    }
}
