<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Category;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Component\DomCrawler\Crawler;

final class AdminCategoriesTest extends AdminWebTestCase
{
    private function nombreDeCategories(): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM category');
    }

    /** Jeton de suppression unitaire (formulaire de confirmation de la liste). */
    private function jetonSuppression(Crawler $crawler): string
    {
        $champ = $crawler->filter('#action-confirmation-form input[name="token"]');
        self::assertCount(1, $champ);

        return (string) $champ->attr('value');
    }

    private function supprimer(Category $categorie): void
    {
        $crawler = $this->client->request('GET', '/admin/category');
        $this->poster('/admin/category/'.$categorie->getId().'/delete', ['token' => $this->jetonSuppression($crawler)]);
    }

    public function testSuppressionDUneCategorieAvecProduitsAfficheUnMessageSansErreur500(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Électriques', 'slug' => 'electriques']);
        ProductFactory::createOne(['category' => $categorie]);
        $this->connecterAdmin();

        $this->supprimer($categorie);

        self::assertResponseRedirects();
        self::assertStringContainsString('contient des produits', $this->texteApresRedirection());
        self::assertSame(1, $this->nombreDeCategories(), 'La catégorie doit être conservée.');
    }

    public function testSuppressionDUneCategorieSansProduitFonctionne(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Vide', 'slug' => 'vide']);
        CategoryFactory::createOne();
        $this->connecterAdmin();

        $this->supprimer($categorie);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->nombreDeCategories(), 'La catégorie vide doit être supprimée, l\'autre conservée.');
        self::assertSame(0, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM category WHERE slug = ?', ['vide']));
    }

    public function testSuppressionSansJetonNeSupprimeRien(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();

        $this->poster('/admin/category/'.$categorie->getId().'/delete');

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
        self::assertSame(1, $this->nombreDeCategories());
    }

    public function testCreationAvecChampsVidesRenvoie422(): void
    {
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/category/new', 'Category');

        $this->soumettre($formulaire, ['Category[name]' => '', 'Category[slug]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invalid-feedback, .form-error-message', 'Les erreurs de validation doivent être affichées.');
        self::assertSame(0, $this->nombreDeCategories());
    }

    public function testCreationAvecSlugInvalideRenvoie422(): void
    {
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/category/new', 'Category');

        $this->soumettre($formulaire, ['Category[name]' => 'Électriques', 'Category[slug]' => 'Pas Valide!']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'minuscules, chiffres et tirets');
        self::assertSame(0, $this->nombreDeCategories());
    }

    public function testCreationValide(): void
    {
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/category/new', 'Category');

        $this->soumettre($formulaire, ['Category[name]' => 'Électriques', 'Category[slug]' => 'electriques']);

        self::assertResponseRedirects();
        self::assertSame(1, $this->nombreDeCategories());
        $categorie = $this->em()->getRepository(Category::class)->findOneBy(['slug' => 'electriques']);
        self::assertSame('Électriques', $categorie?->getName());
    }

    public function testCreationAvecSlugDejaUtiliseNEstPasUneErreur500(): void
    {
        CategoryFactory::createOne(['name' => 'Déjà là', 'slug' => 'deja']);
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/category/new', 'Category');

        $this->soumettre($formulaire, ['Category[name]' => 'Autre', 'Category[slug]' => 'deja']);

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), 'Un slug en double ne doit pas provoquer une erreur serveur.');
        self::assertSame(1, $this->nombreDeCategories());
    }

    /**
     * Suppression en masse d'une catégorie qui contient des produits : tout ou rien, flash et redirection
     * (comme la suppression unitaire), sans page d'erreur ; les données sont conservées.
     */
    public function testSuppressionEnMasseDUneCategorieAvecProduitsNEstPasUneErreur500(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Électriques', 'slug' => 'electriques']);
        ProductFactory::createOne(['category' => $categorie]);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', '/admin/category');
        $bouton = $crawler->filter('[data-action-batch][data-action-name="batchDelete"], [data-action-name="batchDelete"]');
        self::assertGreaterThan(0, $bouton->count(), 'L\'action de suppression en masse est proposée dans la liste.');

        $this->client->catchExceptions(true);
        $this->poster('/admin/category/batch-delete', [
            'batchActionName' => 'batchDelete',
            'entityFqcn' => Category::class,
            'batchActionCsrfToken' => (string) $bouton->first()->attr('data-action-csrf-token'),
            'batchActionEntityIds' => [(string) $categorie->getId()],
        ]);

        self::assertResponseRedirects(null, null, 'Refus avec redirection vers la liste, sans page d\'erreur.');
        self::assertStringContainsString('contient des produits', $this->texteApresRedirection());
        self::assertSame(1, $this->nombreDeCategories(), 'La catégorie doit être conservée.');
        self::assertSame(1, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM product'), 'Le produit doit être conservé.');
    }

    public function testSuppressionEnMasseDeCategoriesVidesFonctionne(): void
    {
        $a = CategoryFactory::createOne();
        $b = CategoryFactory::createOne();
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', '/admin/category');
        $bouton = $crawler->filter('[data-action-name="batchDelete"]');
        self::assertGreaterThan(0, $bouton->count());

        $this->poster('/admin/category/batch-delete', [
            'batchActionName' => 'batchDelete',
            'entityFqcn' => Category::class,
            'batchActionCsrfToken' => (string) $bouton->first()->attr('data-action-csrf-token'),
            'batchActionEntityIds' => [(string) $a->getId(), (string) $b->getId()],
        ]);

        self::assertResponseRedirects();
        self::assertSame(0, $this->nombreDeCategories());
    }

    public function testLeNomDUneCategorieEstEchappeDansLeFlash(): void
    {
        $nom = '<img src=x onerror=alert(1)>';
        $categorie = CategoryFactory::createOne(['name' => $nom, 'slug' => 'xss']);
        ProductFactory::createOne(['category' => $categorie]);
        $this->connecterAdmin();

        $this->supprimer($categorie);
        self::assertResponseRedirects();
        $this->client->followRedirect();

        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString($nom, $html, 'Le nom ne doit jamais être rendu en HTML brut.');
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        self::assertSelectorNotExists('#flash-messages img');
    }
}
