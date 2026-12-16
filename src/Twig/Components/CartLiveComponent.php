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
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\Attribute\PreDehydrate;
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
     * Le navigateur envoie une saisie sous la forme d'un chemin imbriqué
     * (`updated: {"quantities.<uuid>": "6"}`) : le hook `onUpdated` de la prop ne se
     * déclenche pas dans ce cas, d'où le traitement dans applyEditedQuantities().
     *
     * @var array<string, mixed>
     */
    #[LiveProp(writable: true)]
    public array $quantities = [];

    /**
     * Quantités du dernier rendu (non modifiable, protégée par la somme de contrôle) :
     * sert à distinguer une vraie saisie d'une valeur simplement renvoyée par le client.
     *
     * @var array<string, int>
     */
    #[LiveProp]
    public array $renderedQuantities = [];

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

    /**
     * Avant chaque rendu, initial compris : les champs reflètent le panier réel
     * (sans quantités initiales, le champ est vide et la saisie lève l'erreur
     * JavaScript « Invalid model name »).
     */
    #[PreDehydrate]
    public function syncQuantities(): void
    {
        if (!$this->cart->isAvailable()) {
            return;
        }
        $this->quantities = [];
        foreach ($this->cart->getLines() as $line) {
            $this->quantities[$line->product->getId()->toRfc4122()] = $line->quantity;
        }
        $this->renderedQuantities = $this->quantities;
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
     * Applique les quantités saisies par le client, avant toute action.
     *
     * Seules les valeurs différentes de celles du dernier rendu sont des saisies :
     * les autres sont renvoyées telles quelles par le navigateur et ne doivent pas
     * écraser un panier modifié entre-temps (autre onglet). Chaque saisie est
     * revalidée (UUID présent dans le panier, entier ≥ 1, plafonds stock et MAX_QUANTITY).
     */
    #[PostHydrate]
    public function applyEditedQuantities(): void
    {
        foreach ($this->quantities as $productId => $value) {
            $productId = (string) $productId;
            if (\array_key_exists($productId, $this->renderedQuantities) && $value === $this->renderedQuantities[$productId]) {
                continue;
            }
            $line = $this->findLine($productId);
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
