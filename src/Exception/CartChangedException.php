<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsque le panier ne peut plus être commandé tel quel (produit disparu, épuisé ou stock insuffisant).
 */
final class CartChangedException extends \DomainException
{
    /**
     * @param list<string> $productNames noms des produits concernés
     */
    public function __construct(private readonly array $productNames)
    {
        parent::__construct(\sprintf('Le panier a changé : %s.', implode(', ', $productNames)));
    }

    /**
     * @return list<string>
     */
    public function getProductNames(): array
    {
        return $this->productNames;
    }
}
