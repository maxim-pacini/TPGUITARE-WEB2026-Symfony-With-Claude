<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\ProductCondition;
use PHPUnit\Framework\TestCase;

final class ProductConditionTest extends TestCase
{
    public function testLesValeursSontCellesAttendues(): void
    {
        self::assertSame('new', ProductCondition::New->value, 'Valeur « new » attendue.');
        self::assertSame('used', ProductCondition::Used->value, 'Valeur « used » attendue.');
        self::assertSame('vintage', ProductCondition::Vintage->value, 'Valeur « vintage » attendue.');
        self::assertCount(3, ProductCondition::cases(), 'Trois états exactement sont attendus.');
    }

    public function testLesLibellesSontEnFrancais(): void
    {
        self::assertSame('Neuf', ProductCondition::New->label());
        self::assertSame('Occasion', ProductCondition::Used->label());
        self::assertSame('Vintage', ProductCondition::Vintage->label());
    }
}
