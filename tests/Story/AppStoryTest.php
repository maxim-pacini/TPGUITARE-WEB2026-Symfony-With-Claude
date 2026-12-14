<?php

declare(strict_types=1);

namespace App\Tests\Story;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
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
            self::assertGreaterThan(0, $produit->getPriceInCents(), sprintf('Le prix de « %s » doit être strictement positif.', $produit->getName()));
            self::assertGreaterThanOrEqual(0, $produit->getStock(), sprintf('Le stock de « %s » ne doit pas être négatif.', $produit->getName()));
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
}
