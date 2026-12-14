<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Category;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Category::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        // Nom et slug uniques (contraintes d'unicité en base) et cohérents entre eux.
        $suffix = self::faker()->unique()->numberBetween(1, 99999);

        return [
            'name' => 'Catégorie '.$suffix,
            'slug' => 'categorie-'.$suffix,
        ];
    }
}
