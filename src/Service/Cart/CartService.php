<?php

declare(strict_types=1);

namespace App\Service\Cart;

use App\Entity\Product;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Panier stocké en session sous la forme [productUuid (string) => quantité (int)].
 *
 * Les quantités sont toujours plafonnées au stock du produit (le stock n'est pas
 * décrémenté ici, seulement au paiement). Les UUID invalides ou de produits
 * disparus sont ignorés puis nettoyés lors de la lecture des lignes.
 */
class CartService
{
    private const SESSION_KEY = 'cart';

    /** Quantité maximale d'un produit dans le panier : borne aussi les entrées hostiles (pas de dépassement d'entier). */
    public const MAX_QUANTITY = 999;

    /** @var list<CartLine>|null cache de la requête courante, invalidé à chaque écriture */
    private ?array $linesCache = null;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $productRepository,
    ) {
    }

    /**
     * Ajoute $quantity au produit, dans la limite du stock.
     *
     * @return int quantité du produit dans le panier après l'opération (0 si épuisé)
     *
     * @throws \InvalidArgumentException si la quantité n'est pas strictement positive
     */
    public function add(Product $product, int $quantity): int
    {
        $this->assertPositive($quantity);
        $id = $product->getId()->toRfc4122();

        return $this->store($product, ($this->read()[$id] ?? 0) + min($quantity, self::MAX_QUANTITY));
    }

    /**
     * Définit la quantité du produit, dans la limite du stock.
     *
     * @return int quantité effectivement enregistrée (0 si épuisé)
     *
     * @throws \InvalidArgumentException si la quantité n'est pas strictement positive
     */
    public function setQuantity(Product $product, int $quantity): int
    {
        $this->assertPositive($quantity);

        return $this->store($product, $quantity);
    }

    public function remove(Product $product): void
    {
        $this->removeById($product->getId()->toRfc4122());
    }

    public function removeById(string $uuid): void
    {
        $cart = $this->read();
        unset($cart[$uuid]);
        $this->write($cart);
    }

    public function clear(): void
    {
        $this->write([]);
    }

    /**
     * Quantité du produit dans le panier (0 s'il n'y est pas).
     */
    public function getQuantity(Product $product): int
    {
        return $this->read()[$product->getId()->toRfc4122()] ?? 0;
    }

    /**
     * Lignes résolues, dans l'ordre d'ajout. Nettoie la session : UUID invalides,
     * produits disparus ou épuisés retirés, quantités ramenées au stock.
     *
     * @return list<CartLine>
     */
    public function getLines(): array
    {
        if (null !== $this->linesCache) {
            return $this->linesCache;
        }

        $raw = $this->read();
        $products = $this->productRepository->findByUuids(array_keys($raw));

        $lines = [];
        $clean = [];
        foreach ($raw as $id => $quantity) {
            $product = $products[$id] ?? null;
            if (null === $product) {
                continue;
            }
            $quantity = min($quantity, $product->getStock());
            if ($quantity < 1) {
                continue;
            }
            $clean[$id] = $quantity;
            $lines[] = new CartLine($product, $quantity);
        }

        if ($clean !== $raw) {
            $this->write($clean);
        }

        return $this->linesCache = $lines;
    }

    /**
     * Quantités brutes de la session, sans plafonnement au stock ni accès à la base
     * (UUID invalides déjà écartés). Sert au contrôle de stock de la commande.
     *
     * @return array<string, int>
     */
    public function getRawItems(): array
    {
        return $this->read();
    }

    public function getTotalInCents(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->getSubtotalInCents(), $this->getLines()));
    }

    /**
     * Nombre total d'articles (somme des quantités). Lecture de la session seule,
     * sans requête : utilisé à chaque page par le compteur de l'en-tête.
     */
    public function getItemCount(): int
    {
        return array_sum($this->read());
    }

    /**
     * Le panier n'est accessible que dans une requête avec session (pas hors requête,
     * par exemple lors du pré-rendu d'un composant dans un test).
     */
    public function isAvailable(): bool
    {
        try {
            $this->requestStack->getSession();
        } catch (SessionNotFoundException) {
            return false;
        }

        return true;
    }

    public function isEmpty(): bool
    {
        return [] === $this->read();
    }

    private function store(Product $product, int $quantity): int
    {
        $id = $product->getId()->toRfc4122();
        $quantity = min($quantity, $product->getStock(), self::MAX_QUANTITY);

        $cart = $this->read();
        if ($quantity < 1) {
            unset($cart[$id]);
            $quantity = 0;
        } else {
            $cart[$id] = $quantity;
        }
        $this->write($cart);

        return $quantity;
    }

    private function assertPositive(int $quantity): void
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité doit être strictement positive.');
        }
    }

    /**
     * @return array<string, int>
     */
    private function read(): array
    {
        $stored = $this->requestStack->getSession()->get(self::SESSION_KEY, []);
        if (!\is_array($stored)) {
            return [];
        }

        $cart = [];
        foreach ($stored as $id => $quantity) {
            if (\is_string($id) && Uuid::isValid($id) && \is_int($quantity) && $quantity >= 1) {
                $cart[Uuid::fromString($id)->toRfc4122()] = $quantity;
            }
        }

        return $cart;
    }

    /**
     * @param array<string, int> $cart
     */
    private function write(array $cart): void
    {
        $this->linesCache = null;
        $session = $this->requestStack->getSession();
        if ([] === $cart) {
            $session->remove(self::SESSION_KEY);

            return;
        }
        $session->set(self::SESSION_KEY, $cart);
    }
}
