<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Socle des tests fonctionnels du back-office EasyAdmin.
 *
 * Les données se créent AVANT la première requête (le noyau est redémarré entre deux requêtes : les entités
 * Foundry sont alors détachées) ; les vérifications relisent la base par des requêtes neuves.
 */
abstract class AdminWebTestCase extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    protected const string ORIGINE = 'http://localhost';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function connecterAdmin(?User $admin = null): User
    {
        $admin ??= UserFactory::new()->admin()->create();
        $this->client->loginUser($admin);

        return $admin;
    }

    protected function connecterClient(): User
    {
        $client = UserFactory::createOne();
        $this->client->loginUser($client);

        return $client;
    }

    /**
     * Récupère le formulaire EasyAdmin (`new` ou `edit`) d'une page.
     */
    protected function formulaire(string $url, string $nom): Form
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful(\sprintf('La page %s doit s\'afficher.', $url));
        $formulaire = $crawler->filter(\sprintf('form[name="%s"]', $nom));
        self::assertCount(1, $formulaire, \sprintf('Le formulaire « %s » doit être présent sur %s.', $nom, $url));

        return $formulaire->form();
    }

    /**
     * Soumet le formulaire comme le ferait le bouton « Créer / Enregistrer » (champ `ea[newForm][btn]`),
     * avec l'en-tête Origin qu'exige la protection CSRF sans état des formulaires.
     *
     * @param array<string, mixed> $valeurs
     */
    protected function soumettre(Form $formulaire, array $valeurs = [], string $bouton = 'saveAndReturn'): Crawler
    {
        foreach ($valeurs as $nom => $valeur) {
            $formulaire[$nom] = $valeur;
        }

        $donnees = $formulaire->getPhpValues();
        $donnees['ea']['newForm']['btn'] = $bouton;

        return $this->client->request(
            $formulaire->getMethod(),
            $formulaire->getUri(),
            $donnees,
            $formulaire->getPhpFiles(),
            ['HTTP_ORIGIN' => self::ORIGINE],
        );
    }

    /**
     * POST nu (action d'entité, suppression), avec l'en-tête Origin.
     *
     * @param array<string, mixed> $donnees
     */
    protected function poster(string $url, array $donnees = []): Crawler
    {
        return $this->client->request('POST', $url, $donnees, [], ['HTTP_ORIGIN' => self::ORIGINE]);
    }

    /**
     * Suit la redirection et renvoie le texte de la page (pour lire les messages flash).
     */
    protected function texteApresRedirection(): string
    {
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        return (string) preg_replace('/\s+/u', ' ', $this->client->getCrawler()->filter('body')->text());
    }
}
