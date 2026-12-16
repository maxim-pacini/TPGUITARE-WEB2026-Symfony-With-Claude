<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Category;
use App\Entity\Product;
use App\Enum\ProductCondition;
use App\Exception\InsufficientStockException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProductTest extends KernelTestCase
{
    private const MESSAGE_VINTAGE = 'L\'année de fabrication est obligatoire pour un instrument vintage.';

    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->validator = self::getContainer()->get('validator');
    }

    private function produit(): Product
    {
        $categorie = (new Category())->setName('Électriques')->setSlug('electriques');

        return (new Product('Stratus Test', 100000, $categorie))->setStock(5);
    }

    private function violations(Product $produit, string $chemin): ConstraintViolationListInterface
    {
        return $this->validator->validateProperty($produit, $chemin);
    }

    /**
     * Violations d'objet complet (inclut le Callback) filtrées sur un chemin.
     *
     * @return list<string>
     */
    private function violationsSur(Product $produit, string $chemin): array
    {
        $messages = [];
        foreach ($this->validator->validate($produit) as $violation) {
            if ($violation->getPropertyPath() === $chemin) {
                $messages[] = (string) $violation->getMessage();
            }
        }

        return $messages;
    }

    public function testLesValeursParDefautDesCaracteristiques(): void
    {
        $produit = $this->produit();

        self::assertNull($produit->getBrand(), 'Marque nulle par défaut.');
        self::assertNull($produit->getManufactureYear(), 'Année nulle par défaut.');
        self::assertSame(ProductCondition::New, $produit->getCondition(), 'État neuf par défaut.');
        self::assertFalse($produit->isLeftHanded(), 'Droitier par défaut.');
        self::assertNull($produit->getStringCount(), 'Nombre de cordes nul par défaut.');
    }

    public function testLaMarqueEstNormalisee(): void
    {
        self::assertSame('X', $this->produit()->setBrand('  X ')->getBrand(), 'La marque doit être rognée.');
        self::assertNull($this->produit()->setBrand('')->getBrand(), 'Une marque vide devient null.');
        self::assertNull($this->produit()->setBrand('   ')->getBrand(), 'Une marque d\'espaces devient null.');
        self::assertNull($this->produit()->setBrand(null)->getBrand(), 'Null reste null.');
    }

    public function testUneMarqueDe101CaracteresEstRefusee(): void
    {
        $produit = $this->produit()->setBrand(str_repeat('a', 101));
        self::assertCount(1, $this->violations($produit, 'brand'), '101 caractères doivent être refusés.');

        $produit->setBrand(str_repeat('a', 100));
        self::assertCount(0, $this->violations($produit, 'brand'), '100 caractères sont acceptés.');
    }

    public function testAnneeMinimale1800(): void
    {
        self::assertNotSame([], $this->violationsSur($this->produit()->setManufactureYear(1799), 'manufactureYear'), '1799 doit être refusée.');
        self::assertSame([], $this->violationsSur($this->produit()->setManufactureYear(1800), 'manufactureYear'), '1800 doit être acceptée.');
    }

    public function testAnneeMaximaleEstLAnneeCourante(): void
    {
        $courante = (int) date('Y');

        self::assertSame([], $this->violationsSur($this->produit()->setManufactureYear($courante), 'manufactureYear'), 'L\'année courante doit être acceptée.');
        self::assertNotSame([], $this->violationsSur($this->produit()->setManufactureYear($courante + 1), 'manufactureYear'), 'L\'année suivante doit être refusée.');
    }

    public function testAnneeNulleAcceptee(): void
    {
        self::assertSame([], $this->violationsSur($this->produit()->setManufactureYear(null), 'manufactureYear'), 'Une année nulle est acceptée pour un produit neuf.');
    }

    public function testVintageSansAnneeEstRefuse(): void
    {
        $produit = $this->produit()->setCondition(ProductCondition::Vintage);

        self::assertSame([self::MESSAGE_VINTAGE], $this->violationsSur($produit, 'manufactureYear'), 'Un vintage sans année doit lever le message dédié.');
    }

    public function testVintageAvecAnneeEstAccepte(): void
    {
        $produit = $this->produit()->setCondition(ProductCondition::Vintage)->setManufactureYear(1962);

        self::assertSame([], $this->violationsSur($produit, 'manufactureYear'), 'Un vintage avec année est valide.');
    }

    public function testNeufEtOccasionSansAnneeSontAcceptes(): void
    {
        foreach ([ProductCondition::New, ProductCondition::Used] as $etat) {
            $produit = $this->produit()->setCondition($etat);
            self::assertSame([], $this->violationsSur($produit, 'manufactureYear'), \sprintf('L\'état « %s » n\'exige pas d\'année.', $etat->label()));
        }
    }

    public function testNombreDeCordes(): void
    {
        foreach ([3, 13] as $cordes) {
            self::assertCount(1, $this->violations($this->produit()->setStringCount($cordes), 'stringCount'), \sprintf('%d cordes doivent être refusées.', $cordes));
        }
        foreach ([4, 12, null] as $cordes) {
            self::assertCount(0, $this->violations($this->produit()->setStringCount($cordes), 'stringCount'), \sprintf('%s cordes doivent être acceptées.', var_export($cordes, true)));
        }
    }

    public function testDecreaseStockRetireLaQuantite(): void
    {
        self::assertSame(2, $this->produit()->decreaseStock(3)->getStock(), '5 - 3 = 2.');
        self::assertSame(0, $this->produit()->decreaseStock(5)->getStock(), 'Retirer tout le stock est permis.');
    }

    public function testDecreaseStockInsuffisantLeveUneException(): void
    {
        $produit = $this->produit();

        try {
            $produit->decreaseStock(6);
            self::fail('Une InsufficientStockException était attendue.');
        } catch (InsufficientStockException) {
            self::assertSame(5, $produit->getStock(), 'Le stock ne doit pas changer après un refus.');
        }
    }

    public function testQuantitesInvalidesRefusees(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->produit()->decreaseStock(0);
    }

    public function testIncreaseStockAjouteLaQuantite(): void
    {
        self::assertSame(8, $this->produit()->increaseStock(3)->getStock(), '5 + 3 = 8.');
    }

    public function testIncreaseStockQuantiteInvalideRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->produit()->increaseStock(0);
    }

    public function testPrixEtStockTropGrandsSontRefuses(): void
    {
        $produit = $this->produit()->setPriceInCents(Product::MAX_PRICE_IN_CENTS + 1)->setStock(Product::MAX_STOCK + 1);
        self::assertCount(1, $this->violations($produit, 'priceInCents'));
        self::assertCount(1, $this->violations($produit, 'stock'));

        $limite = $this->produit()->setPriceInCents(Product::MAX_PRICE_IN_CENTS)->setStock(Product::MAX_STOCK);
        self::assertCount(0, $this->violations($limite, 'priceInCents'));
        self::assertCount(0, $this->violations($limite, 'stock'));
    }

    public function testLePrixMaximalFois999TientDansUnIntUnsigned(): void
    {
        self::assertLessThanOrEqual(4_294_967_295, Product::MAX_PRICE_IN_CENTS * 999);
    }

    /** @return iterable<string, array{int, int, bool}> */
    public static function dimensionsImage(): iterable
    {
        yield '6000 x 1 accepté' => [6000, 1, true];
        yield 'trop large' => [6001, 1, false];
        yield 'trop haute' => [1, 6001, false];
        yield 'trop de pixels (25 Mpx)' => [5000, 5000, false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('dimensionsImage')]
    public function testLesDimensionsDeLImageSontLimitees(int $largeur, int $hauteur, bool $acceptee): void
    {
        $chemin = sys_get_temp_dir().'/dim-'.bin2hex(random_bytes(4)).'.png';
        \assert($largeur > 0 && $hauteur > 0);
        $image = imagecreate($largeur, $hauteur);
        self::assertNotFalse($image);
        imagecolorallocate($image, 255, 255, 255);
        imagepng($image, $chemin);

        try {
            $produit = $this->produit();
            $produit->setImageFile(new \Symfony\Component\HttpFoundation\File\File($chemin));
            self::assertCount($acceptee ? 0 : 1, $this->violations($produit, 'imageFile'));
        } finally {
            @unlink($chemin);
        }
    }
}
