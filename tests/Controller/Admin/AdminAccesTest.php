<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CreeCommandes;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Contrôle d'accès du back-office : anonyme (redirection vers la connexion), client (403), administrateur (200).
 */
final class AdminAccesTest extends AdminWebTestCase
{
    use CreeCommandes;

    /** @return iterable<string, array{string}> */
    public static function pagesIndex(): iterable
    {
        yield 'tableau de bord' => ['/admin'];
        yield 'produits' => ['/admin/product'];
        yield 'catégories' => ['/admin/category'];
        yield 'commandes' => ['/admin/order'];
        yield 'comptes' => ['/admin/user'];
    }

    #[DataProvider('pagesIndex')]
    public function testAnonymeEstRedirigeVersLaConnexion(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseRedirects('http://localhost/connexion', null, \sprintf('%s doit rediriger un anonyme vers la connexion.', $url));
    }

    #[DataProvider('pagesIndex')]
    public function testClientSimpleRecoitUn403(string $url): void
    {
        $this->connecterClient();

        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(403, \sprintf('%s doit être interdit à un simple client.', $url));
    }

    #[DataProvider('pagesIndex')]
    public function testAdministrateurAccedeALaPage(string $url): void
    {
        $this->connecterAdmin();

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful(\sprintf('%s doit s\'afficher pour un administrateur.', $url));
    }

    public function testActionsDEcritureInterditesAuxClients(): void
    {
        $categorie = CategoryFactory::createOne();
        $client = UserFactory::createOne();
        $commande = $this->creerCommande($client, [[ProductFactory::createOne(['stock' => 5]), 1]], ['pay']);
        $this->client->loginUser($client);

        $this->poster('/admin/order/'.$commande->getId()->toRfc4122().'/ship');
        self::assertResponseStatusCodeSame(403, 'Un client ne doit pas pouvoir expédier une commande.');

        $this->poster('/admin/category/'.$categorie->getId().'/delete');
        self::assertResponseStatusCodeSame(403, 'Un client ne doit pas pouvoir supprimer une catégorie.');
    }
}
