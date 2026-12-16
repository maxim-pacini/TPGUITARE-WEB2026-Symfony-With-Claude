<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\Cart\CartService;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Bouton « Ajouter au panier ». Le produit est identifié par son UUID (prop non
 * modifiable par le client, protégée par la somme de contrôle Live) ; la quantité,
 * elle, est modifiable donc revalidée côté serveur.
 */
#[AsLiveComponent('AddToCartButton')]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public string $productId = '';

    /** Affiche le champ de choix de la quantité (fiche produit) ou non (cartes du catalogue). */
    #[LiveProp]
    public bool $showQuantity = false;

    #[LiveProp(writable: true)]
    public int $quantity = 1;

    public ?string $message = null;
    public bool $messageIsError = false;

    private ?Product $product = null;

    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly CartService $cart,
    ) {
    }

    public function getProduct(): ?Product
    {
        if (null === $this->product && Uuid::isValid($this->productId)) {
            $this->product = $this->productRepository->find(Uuid::fromString($this->productId));
        }

        return $this->product;
    }

    public function isAvailable(): bool
    {
        return (bool) $this->getProduct()?->getStock();
    }

    public function getInCart(): int
    {
        $product = $this->getProduct();

        return null === $product ? 0 : $this->cart->getQuantity($product);
    }

    #[LiveAction]
    public function add(): void
    {
        $product = $this->getProduct();
        if (null === $product || !$this->isAvailable()) {
            $this->fail('Ce produit est actuellement indisponible.');

            return;
        }

        // Entrée non fiable : on exige un entier strictement positif.
        $requested = min($this->showQuantity ? $this->quantity : 1, CartService::MAX_QUANTITY);
        if ($requested < 1) {
            $this->quantity = 1;
            $this->fail('La quantité doit être d\'au moins 1.');

            return;
        }

        $before = $this->cart->getQuantity($product);
        $after = $this->cart->add($product, $requested);

        if ($after < min($before + $requested, CartService::MAX_QUANTITY)) {
            $this->quantity = 1;
            $this->fail(\sprintf('Stock limité : %d exemplaire(s) disponible(s), quantité ramenée à %d dans votre panier.', $product->getStock(), $after));
        } else {
            $this->message = \sprintf('« %s » ajouté au panier (%d dans votre panier).', $product->getName(), $after);
            $this->messageIsError = false;
        }

        $this->emit('cart:updated');
    }

    private function fail(string $message): void
    {
        $this->message = $message;
        $this->messageIsError = true;
    }
}
