<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\RegistrationData;
use PHPUnit\Framework\TestCase;

final class RegistrationDataTest extends TestCase
{
    public function testEmailEstNettoyeEtMisEnMinuscules(): void
    {
        $donnees = new RegistrationData();
        $donnees->email = '  Foo@Example.COM ';

        self::assertSame('foo@example.com', $donnees->email);
    }

    public function testValeursNullesDeviennentChainesVides(): void
    {
        $donnees = new RegistrationData();
        $donnees->firstName = null;
        $donnees->lastName = null;
        $donnees->email = null;
        $donnees->plainPassword = null;

        self::assertSame('', $donnees->firstName);
        self::assertSame('', $donnees->lastName);
        self::assertSame('', $donnees->email);
        self::assertSame('', $donnees->plainPassword);
    }

    public function testPrenomEtNomSontNettoyes(): void
    {
        $donnees = new RegistrationData();
        $donnees->firstName = '  Jimi ';
        $donnees->lastName = " Hendrix\n";

        self::assertSame('Jimi', $donnees->firstName);
        self::assertSame('Hendrix', $donnees->lastName);
    }
}
