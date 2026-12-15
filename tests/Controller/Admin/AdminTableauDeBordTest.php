<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\DashboardController;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CreeCommandes;

final class AdminTableauDeBordTest extends AdminWebTestCase
{
    use CreeCommandes;

    /** Valeur affichée sous le libellé donné. */
    private function indicateur(string $libelle): string
    {
        $carte = $this->client->getCrawler()->filter('.card')->reduce(
            static fn ($c): bool => str_contains($c->text(), $libelle),
        );
        self::assertCount(1, $carte, \sprintf('La carte « %s » doit exister.', $libelle));

        return trim(str_replace("\u{00A0}", ' ', $carte->filter('.display-6')->text()));
    }

    public function testIndicateursSansDonnees(): void
    {
        $this->connecterAdmin();

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSame('0', $this->indicateur('Commandes à expédier'));
        self::assertSame('0', $this->indicateur('Commandes en attente de paiement'));
        self::assertSame('0', $this->indicateur('stock faible'));
        self::assertSame('0,00 €', $this->indicateur('Chiffre d\'affaires'));
        self::assertSelectorTextContains('body', 'Aucun produit en stock faible.');
    }

    public function testIndicateursRefletentLesDonnees(): void
    {
        $client = UserFactory::createOne();
        $guitare = ProductFactory::createOne(['stock' => 20, 'priceInCents' => 123456, 'name' => 'Guitare stock sain']);
        $this->creerCommande($client, [[$guitare, 1]], ['pay']);                // à expédier, 1 234,56 €
        $this->creerCommande($client, [[$guitare, 2]], ['pay']);                // à expédier, 2 469,12 €
        $this->creerCommande($client, [[$guitare, 1]], ['pay', 'ship']);        // expédiée, 1 234,56 €
        $this->creerCommande($client, [[$guitare, 1]]);                         // en attente
        $this->creerCommande($client, [[$guitare, 1]], ['pay', 'refund']);      // remboursée : hors chiffre d'affaires
        $this->creerCommande($client, [[$guitare, 1]], ['cancel']);             // annulée : hors chiffre d'affaires
        ProductFactory::createOne(['stock' => 0, 'name' => 'Produit épuisé']);
        ProductFactory::createOne(['stock' => DashboardController::LOW_STOCK_THRESHOLD, 'name' => 'Produit au seuil']);
        ProductFactory::createOne(['stock' => DashboardController::LOW_STOCK_THRESHOLD + 1, 'name' => 'Produit hors seuil']);
        $this->connecterAdmin();

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSame('2', $this->indicateur('Commandes à expédier'), 'Deux commandes payées non expédiées.');
        self::assertSame('1', $this->indicateur('Commandes en attente de paiement'));
        self::assertSame('2', $this->indicateur('stock faible'), 'Épuisé et au seuil (inclusif) ; pas le produit hors seuil.');
        // (1 + 2 + 1) x 1 234,56 € = 4 938,24 € ; séparateur de milliers : espace fine insécable.
        self::assertSame("4\u{202F}938,24 €", $this->indicateur('Chiffre d\'affaires'), 'Payées + expédiées, au centime près.');
        self::assertSelectorTextContains('body', 'Produit épuisé');
        self::assertSelectorTextContains('body', 'Produit au seuil');
        self::assertSelectorTextNotContains('body', 'Produit hors seuil');
        self::assertSelectorTextNotContains('body', 'Guitare stock sain');
    }

    public function testLesLiensDesIndicateursPointentVersLesListesFiltrees(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 20]);
        $payee = $this->creerCommande($client, [[$produit, 1]], ['pay']);
        $attente = $this->creerCommande($client, [[$produit, 1]]);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', '/admin');
        $liens = $crawler->filter('.card a')->each(static fn ($a): string => (string) $a->attr('href'));

        self::assertCount(3, $liens);
        self::assertStringStartsWith('http://localhost/admin/order?', $liens[0]);
        self::assertStringContainsString('paid', $liens[0]);
        self::assertStringContainsString('pending_payment', $liens[1]);
        self::assertStringStartsWith('http://localhost/admin/product?', $liens[2]);

        $this->client->request('GET', $liens[0]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $payee->getReference());
        self::assertSelectorTextNotContains('body', $attente->getReference());

        $this->client->request('GET', $liens[1]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $attente->getReference());
        self::assertSelectorTextNotContains('body', $payee->getReference());
    }
}
