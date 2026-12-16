<?php

declare(strict_types=1);

namespace App\Tests\Story;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\ProductCondition;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AppStoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        AppStory::load();
    }

    protected function tearDown(): void
    {
        // Les images de démo de test vivent dans var/test-uploads (paramètre app.demo_uploads_dir).
        (new Filesystem())->remove(self::getContainer()->getParameter('kernel.project_dir').'/var/test-uploads');
        parent::tearDown();
    }

    public function testLesCinqCategoriesAttenduesSontChargees(): void
    {
        $slugs = array_map(
            static fn (Category $c): string => $c->getSlug(),
            $this->em->getRepository(Category::class)->findAll(),
        );
        sort($slugs);

        self::assertSame(['accessoires', 'acoustiques', 'basses', 'classiques', 'electriques'], $slugs, 'Les 5 catégories de démo doivent exister avec les bons slugs.');
    }

    public function testAuMoinsVingtCinqProduitsSontCharges(): void
    {
        $nombre = $this->em->getRepository(Product::class)->count([]);

        self::assertGreaterThanOrEqual(25, $nombre, 'La démo doit contenir au moins 25 produits.');
    }

    public function testAdminADuRoleAdminEtUnMotDePasseHacheValide(): void
    {
        $admin = $this->em->getRepository(User::class)->findOneBy(['email' => 'admin@demo.test']);

        self::assertInstanceOf(User::class, $admin, 'Le compte admin de démo doit exister.');
        self::assertContains('ROLE_ADMIN', $admin->getRoles(), 'L\'admin doit avoir ROLE_ADMIN.');
        self::assertNotSame('demo1234', $admin->getPassword(), 'Le mot de passe ne doit pas être stocké en clair.');

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($admin, 'demo1234'), 'Le mot de passe haché doit correspondre à « demo1234 ».');
        self::assertFalse($hasher->isPasswordValid($admin, 'mauvais'), 'Un mauvais mot de passe doit être refusé.');
    }

    public function testLeClientDeDemoExisteSansRoleAdmin(): void
    {
        $client = $this->em->getRepository(User::class)->findOneBy(['email' => 'client@demo.test']);

        self::assertInstanceOf(User::class, $client, 'Le compte client de démo doit exister.');
        self::assertNotContains('ROLE_ADMIN', $client->getRoles(), 'Le client ne doit pas être administrateur.');
    }

    public function testAucunMontantNiStockNegatif(): void
    {
        foreach ($this->em->getRepository(Product::class)->findAll() as $produit) {
            self::assertGreaterThan(0, $produit->getPriceInCents(), \sprintf('Le prix de « %s » doit être strictement positif.', $produit->getName()));
            self::assertGreaterThanOrEqual(0, $produit->getStock(), \sprintf('Le stock de « %s » ne doit pas être négatif.', $produit->getName()));
        }
    }

    public function testAuMoinsUnProduitEstEnRupture(): void
    {
        $enRupture = $this->em->getRepository(Product::class)->count(['stock' => 0]);

        self::assertGreaterThanOrEqual(1, $enRupture, 'Au moins un produit doit être à stock 0 pour les tests de stock.');
    }

    public function testLesImagesDeDemoNePolluentPasLeDossierDeDev(): void
    {
        $dossierTest = self::getContainer()->getParameter('kernel.project_dir').'/var/test-uploads/products';

        self::assertNotEmpty(glob($dossierTest.'/demo-*'), 'En test, les images de démo doivent être copiées dans var/test-uploads.');
    }

    /** @return list<Product> */
    private function produits(): array
    {
        return $this->em->getRepository(Product::class)->findAll();
    }

    public function testTousLesProduitsOntUneMarque(): void
    {
        foreach ($this->produits() as $produit) {
            self::assertNotNull($produit->getBrand(), \sprintf('« %s » doit avoir une marque.', $produit->getName()));
        }
    }

    public function testLesEtatsEtLeGaucherSontRepresentes(): void
    {
        $etats = array_map(static fn (Product $p): ProductCondition => $p->getCondition(), $this->produits());

        self::assertContains(ProductCondition::Vintage, $etats, 'Au moins un produit vintage.');
        self::assertContains(ProductCondition::Used, $etats, 'Au moins un produit d\'occasion.');
        self::assertNotSame([], array_filter($this->produits(), static fn (Product $p): bool => $p->isLeftHanded()), 'Au moins un instrument gaucher.');
    }

    public function testToutVintageADeLAnnee(): void
    {
        foreach ($this->produits() as $produit) {
            if (ProductCondition::Vintage === $produit->getCondition()) {
                self::assertNotNull($produit->getManufactureYear(), \sprintf('Le vintage « %s » doit avoir une année.', $produit->getName()));
            }
        }
    }

    public function testLesAccessoiresNOntPasDeNombreDeCordesSaufLesJeuxDeCordes(): void
    {
        foreach ($this->produits() as $produit) {
            if ('accessoires' !== $produit->getCategory()->getSlug() || str_starts_with($produit->getName(), 'Jeu de cordes')) {
                continue;
            }
            self::assertNull($produit->getStringCount(), \sprintf('« %s » ne doit pas avoir de nombre de cordes.', $produit->getName()));
            self::assertFalse($produit->isLeftHanded(), \sprintf('« %s » n\'est pas gaucher.', $produit->getName()));
            self::assertSame(ProductCondition::New, $produit->getCondition(), \sprintf('« %s » est neuf.', $produit->getName()));
        }
    }

    public function testLaDouzeCordesADouzeCordes(): void
    {
        $produit = $this->em->getRepository(Product::class)->findOneBy(['name' => 'Douze cordes Americana']);

        self::assertInstanceOf(Product::class, $produit);
        self::assertSame(12, $produit->getStringCount(), 'La douze cordes doit avoir 12 cordes.');
    }

    public function testChaqueProduitDeLaStoryPasseLeValidateur(): void
    {
        $validateur = self::getContainer()->get(ValidatorInterface::class);

        foreach ($this->produits() as $produit) {
            $violations = $validateur->validate($produit);
            self::assertCount(0, $violations, \sprintf('« %s » doit être valide : %s', $produit->getName(), (string) $violations));
        }
    }
}
