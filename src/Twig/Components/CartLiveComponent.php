<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\Cart\CartLine;
use App\Service\Cart\CartService;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Page panier : lignes, quantités modifiables, suppression, total.
 *
 * Tout ce qui vient du client (UUID de ligne, quantités) est non fiable : les
 * UUID sont comparés aux lignes réellement présentes dans le panier et les
 * quantités sont revalidées, puis plafonnées au stock par CartService.
 */
#[AsLiveComponent('CartLiveComponent')]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /**
     * Quantités saisies, indexées par UUID de produit (champ numérique de chaque ligne).
     *
     * @var array<string, mixed>
     */
    #[LiveProp(writable: true, onUpdated: 'onQuantitiesUpdated')]
    public array $quantities = [];

    public ?string $message = null;
    public bool $messageIsError = false;

    public function __construct(private readonly CartService $cart)
    {
    }

    /**
     * @return list<CartLine>
     */
    public function getLines(): array
    {
        return $this->cart->getLines();
    }

    public function getTotalInCents(): int
    {
        return $this->cart->getTotalInCents();
    }

    public function getItemCount(): int
    {
        return $this->cart->getItemCount();
    }

    #[PreReRender]
    public function syncQuantities(): void
    {
        $this->quantities = [];
        foreach ($this->cart->getLines() as $line) {
            $this->quantities[$line->product->getId()->toRfc4122()] = $line->quantity;
        }
    }

    #[LiveAction]
    public function increment(#[LiveArg] string $productId): void
    {
        $line = $this->findLine($productId);
        if (null !== $line) {
            $this->applyQuantity($line, $line->quantity + 1);
        }
    }

    #[LiveAction]
    public function decrement(#[LiveArg] string $productId): void
    {
        $line = $this->findLine($productId);
        if (null === $line) {
            return;
        }
        if ($line->quantity <= 1) {
            $this->message = 'La quantité minimale est 1 ; utilisez « Retirer » pour supprimer l\'article.';
            $this->messageIsError = true;

            return;
        }
        $this->applyQuantity($line, $line->quantity - 1);
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $productId): void
    {
        $line = $this->findLine($productId);
        if (null === $line) {
            return;
        }
        $this->cart->remove($line->product);
        $this->message = \sprintf('« %s » retiré du panier.', $line->product->getName());
        $this->messageIsError = false;
        $this->emit('cart:updated');
    }

    #[LiveAction]
    public function clear(): void
    {
        $this->cart->clear();
        $this->message = 'Votre panier a été vidé.';
        $this->messageIsError = false;
        $this->emit('cart:updated');
    }

    /**
     * Hook appelé quand le client modifie une quantité saisie.
     *
     * @param array<string, mixed> $previous
     */
    public function onQuantitiesUpdated(mixed $previous = null): void
    {
        foreach ($this->quantities as $productId => $value) {
            $line = $this->findLine((string) $productId);
            if (null === $line) {
                continue;
            }
            $quantity = filter_var($value, \FILTER_VALIDATE_INT);
            if (false === $quantity || $quantity < 1) {
                $this->message = \sprintf('Quantité invalide pour « %s » : saisissez un nombre entier d\'au moins 1.', $line->product->getName());
                $this->messageIsError = true;

                continue;
            }
            $quantity = min($quantity, CartService::MAX_QUANTITY);
            if ($quantity !== $line->quantity) {
                $this->applyQuantity($line, $quantity);
            }
        }
    }

    private function applyQuantity(CartLine $line, int $quantity): void
    {
        $stored = $this->cart->setQuantity($line->product, $quantity);
        if ($stored < $quantity) {
            $this->message = \sprintf('Stock limité : seulement %d exemplaire(s) de « %s » disponible(s).', $stored, $line->product->getName());
            $this->messageIsError = true;
        } else {
            $this->message = null;
        }
        $this->emit('cart:updated');
    }

    private function findLine(string $productId): ?CartLine
    {
        if (!Uuid::isValid($productId)) {
            return null;
        }
        $id = Uuid::fromString($productId)->toRfc4122();
        foreach ($this->cart->getLines() as $line) {
            if ($line->product->getId()->toRfc4122() === $id) {
                return $line;
            }
        }

        return null;
    }
}
