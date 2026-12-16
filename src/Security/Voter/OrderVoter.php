<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Accès aux commandes : réservé au client propriétaire.
 *
 * @extends Voter<string, Order>
 */
final class OrderVoter extends Voter
{
    public const string VIEW = 'ORDER_VIEW';
    public const string CANCEL = 'ORDER_CANCEL';
    public const string PAY = 'ORDER_PAY';

    public function __construct(private readonly WorkflowInterface $orderProcessStateMachine)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::CANCEL, self::PAY], true) && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$subject->getCustomer()->getId()->equals($user->getId())) {
            return false;
        }

        return match ($attribute) {
            self::VIEW => true,
            self::CANCEL => $this->orderProcessStateMachine->can($subject, 'cancel'),
            self::PAY => $this->orderProcessStateMachine->can($subject, 'pay'),
            default => false,
        };
    }
}
