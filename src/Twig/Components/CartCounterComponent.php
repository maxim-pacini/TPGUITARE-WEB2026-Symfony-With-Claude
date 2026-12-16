<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\Cart\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Compteur d'articles de l'en-tête, rafraîchi par l'événement Live « cart:updated ».
 */
#[AsLiveComponent('CartCounter')]
final class CartCounterComponent
{
    use DefaultActionTrait;

    public function __construct(private readonly CartService $cart)
    {
    }

    public function getCount(): int
    {
        return $this->cart->getItemCount();
    }

    #[LiveListener('cart:updated')]
    public function refresh(): void
    {
        // Rien à faire : le rendu relit le panier en session.
    }
}
