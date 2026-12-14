<?php

declare(strict_types=1);

namespace App\Enum;

enum ProductCondition: string
{
    case New = 'new';
    case Used = 'used';
    case Vintage = 'vintage';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Neuf',
            self::Used => 'Occasion',
            self::Vintage => 'Vintage',
        };
    }
}
