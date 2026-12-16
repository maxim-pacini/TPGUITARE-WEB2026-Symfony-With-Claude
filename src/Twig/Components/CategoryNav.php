<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent('CategoryNav')]
final class CategoryNav
{
    public function __construct(private readonly CategoryRepository $categoryRepository)
    {
    }

    /**
     * @return list<Category>
     */
    public function getCategories(): array
    {
        return $this->categoryRepository->findAllOrderedByName();
    }
}
