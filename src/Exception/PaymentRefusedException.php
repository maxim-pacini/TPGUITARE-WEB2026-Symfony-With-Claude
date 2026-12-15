<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsqu'un paiement ne peut pas être appliqué (stock insuffisant, produit supprimé, commande plus payable).
 * Aucune transition n'a eu lieu : la commande reste dans son état d'origine.
 */
final class PaymentRefusedException extends \DomainException
{
    /**
     * @param list<string> $reasons motifs lisibles par le client (un par produit ou un motif général)
     */
    public function __construct(private readonly array $reasons)
    {
        parent::__construct('Paiement refusé : '.implode(' ; ', $reasons));
    }

    /**
     * @return list<string>
     */
    public function getReasons(): array
    {
        return $this->reasons;
    }
}
