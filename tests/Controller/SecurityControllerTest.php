<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Factory\UserFactory;
use App\Service\Security\UserRegistration;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class SecurityControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string ORIGINE = 'http://localhost';
    private const string MOT_DE_PASSE_VALIDE = 'un-mot-de-passe-solide-42';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private function poster(string $url, array $donnees, bool $avecOrigine = true): void
    {
        $this->client->request('POST', $url, $donnees, [], $avecOrigine ? ['HTTP_ORIGIN' => self::ORIGINE] : []);
    }

    private function connecter(string $email, string $motDePasse = UserFactory::MOT_DE_PASSE_DEMO, bool $seSouvenir = false): void
    {
        $donnees = ['_username' => $email, '_password' => $motDePasse, '_csrf_token' => 'csrf-token'];
        if ($seSouvenir) {
            $donnees['_remember_me'] = 'on';
        }
        $this->poster('/connexion', $donnees);
    }

    /**
     * @param array<string, mixed> $surcharge
     *
     * @return array<string, mixed>
     */
    private function donneesInscription(array $surcharge = []): array
    {
        $champs = $surcharge + [
            'firstName' => 'Jimi',
            'lastName' => 'Hendrix',
            'email' => 'Jimi@Example.TEST',
            'plainPassword' => ['first' => self::MOT_DE_PASSE_VALIDE, 'second' => self::MOT_DE_PASSE_VALIDE],
        ];
        $champs['_token'] = 'csrf-token';

        return ['registration_form' => $champs];
    }

    private function utilisateur(string $email): ?User
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    public function testPageConnexionAfficheLeFormulaireEtLeJeton(): void
    {
        $this->client->request('GET', '/connexion');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('input[name="_csrf_token"]', 'Le champ de jeton CSRF doit être présent.');
        self::assertSelectorExists('input[name="_username"]');
    }

    public function testPageInscriptionAfficheLeFormulaireEtLeJeton(): void
    {
        $this->client->request('GET', '/inscription');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('input[name="registration_form[_token]"]', 'Le champ de jeton CSRF doit être présent.');
    }

    public function testConnexionReussieRedirigeVersLeCatalogue(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test', 'firstName' => 'Marie']);

        $this->connecter('marie@example.test');

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.user-nav', 'Bonjour Marie');
        self::assertSelectorExists('button.btn-link', 'Le bouton Déconnexion doit être présent.');
        self::assertSelectorTextContains('.user-nav', 'Déconnexion');
    }

    public function testConnexionRedirigeVersLaPageProtegeeDemandee(): void
    {
        // /admin (EasyAdmin) est la page protégée : le pare-feu mémorise l'URL demandée avant la connexion.
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('http://localhost/connexion');
        UserFactory::new()->admin()->create(['email' => 'admin@example.test']);
        $this->connecter('admin@example.test');
        self::assertResponseRedirects('http://localhost/admin', null, 'Le target path doit être respecté.');
    }

    public function testMauvaisMotDePasseAfficheIdentifiantsInvalides(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test']);

        $this->connecter('marie@example.test', 'mauvais-mot-de-passe');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-error', 'Identifiants invalides.');
    }

    public function testEmailInconnuAfficheLeMemeMessage(): void
    {
        $this->connecter('inconnu@example.test');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-error', 'Identifiants invalides.');
    }

    public function testConnexionSansJetonNiOrigineEstRefusee(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test']);

        $this->client->request('POST', '/connexion', ['_username' => 'marie@example.test', '_password' => UserFactory::MOT_DE_PASSE_DEMO]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-error', 'Jeton CSRF invalide');
        self::assertSelectorNotExists('button.btn-link', 'Aucune session ne doit avoir été ouverte.');
    }

    public function testConnexionAvecOrigineEtrangereEstRefusee(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test']);

        $this->client->request('POST', '/connexion', [
            '_username' => 'marie@example.test', '_password' => UserFactory::MOT_DE_PASSE_DEMO, '_csrf_token' => 'csrf-token',
        ], [], ['HTTP_ORIGIN' => 'http://pirate.example']);
        $this->client->followRedirect();

        self::assertSelectorNotExists('button.btn-link', 'Une origine étrangère ne doit pas permettre la connexion.');
    }

    public function testSeSouvenirDeMoiPoseLeCookie(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test']);

        $this->connecter('marie@example.test', UserFactory::MOT_DE_PASSE_DEMO, true);

        self::assertNotNull($this->client->getCookieJar()->get('REMEMBERME'), 'Le cookie REMEMBERME doit être posé.');
    }

    public function testSansSeSouvenirDeMoiPasDeCookie(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test']);

        $this->connecter('marie@example.test');

        self::assertNull($this->client->getCookieJar()->get('REMEMBERME'));
    }

    public function testDeconnexionPostAvecJetonDeconnecteLUtilisateur(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test']);
        $this->connecter('marie@example.test');
        $this->client->followRedirect();
        self::assertSelectorExists('button.btn-link');

        $this->poster('/deconnexion', ['_csrf_token' => 'csrf-token']);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorNotExists('button.btn-link', 'L\'utilisateur ne doit plus être connecté.');
        self::assertSelectorExists('a[href="/connexion"]');
    }

    public function testDeconnexionEnGetRenvoie405(): void
    {
        $this->client->request('GET', '/deconnexion');

        self::assertResponseStatusCodeSame(405);
    }

    public function testUtilisateurConnecteEstRedirigeDepuisConnexion(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/connexion');

        self::assertResponseRedirects('/', null, 'Un utilisateur connecté ne doit pas voir /connexion.');
    }

    public function testUtilisateurConnecteEstRedirigeDepuisInscription(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/inscription');

        self::assertResponseRedirects('/', null, 'Un utilisateur connecté ne doit pas voir /inscription.');
    }

    public function testUtilisateurConnecteParFormulaireEstRedirigeDepuisConnexion(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test']);
        $this->connecter('marie@example.test');

        $this->client->request('GET', '/connexion');

        self::assertResponseRedirects('/');
    }

    public function testInscriptionValideCreeLeCompteEtConnecte(): void
    {
        $this->poster('/inscription', $this->donneesInscription());

        self::assertResponseRedirects('/');
        $utilisateur = $this->utilisateur('jimi@example.test');
        self::assertNotNull($utilisateur, 'L\'utilisateur doit être en base, email en minuscules.');
        self::assertNotSame(self::MOT_DE_PASSE_VALIDE, $utilisateur->getPassword(), 'Le mot de passe doit être haché.');
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($utilisateur, self::MOT_DE_PASSE_VALIDE));
        self::assertContains('ROLE_USER', $utilisateur->getRoles());
        self::assertNotContains('ROLE_ADMIN', $utilisateur->getRoles());

        $this->client->followRedirect();
        self::assertSelectorTextContains('.user-nav', 'Bonjour Jimi');
        self::assertSelectorTextContains('.alert-success', 'Bienvenue Jimi, votre compte a bien été créé.');
    }

    public function testInscriptionRefuseeEmailDejaUtilise(): void
    {
        UserFactory::createOne(['email' => 'jimi@example.test']);

        $this->poster('/inscription', $this->donneesInscription());

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un compte existe déjà avec cet email.');
    }

    public function testInscriptionRefuseeEmailInvalide(): void
    {
        $this->poster('/inscription', $this->donneesInscription(['email' => 'pas-un-email']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', "Cet email n'est pas valide.");
        self::assertNull($this->utilisateur('pas-un-email'));
    }

    public function testInscriptionRefuseeMotDePasseTropCourt(): void
    {
        $court = 'court1234';
        $this->poster('/inscription', $this->donneesInscription(['plainPassword' => ['first' => $court, 'second' => $court]]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le mot de passe doit contenir au moins 12 caractères.');
        self::assertNull($this->utilisateur('jimi@example.test'));
    }

    public function testInscriptionRefuseeConfirmationDifferente(): void
    {
        $this->poster('/inscription', $this->donneesInscription(['plainPassword' => ['first' => self::MOT_DE_PASSE_VALIDE, 'second' => 'une-autre-valeur-42']]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Les deux mots de passe ne correspondent pas.');
        self::assertNull($this->utilisateur('jimi@example.test'));
    }

    public function testInscriptionRefuseeMotDePasseTropLong(): void
    {
        $long = str_repeat('a', 4097);
        $this->poster('/inscription', $this->donneesInscription(['plainPassword' => ['first' => $long, 'second' => $long]]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le mot de passe est trop long.');
        self::assertNull($this->utilisateur('jimi@example.test'));
    }

    /**
     * BUG RAPPORTÉ : RegistrationData::$firstName/$lastName sont typées « string » non nullables et
     * le formulaire n'a pas d'« empty_data » : un champ vide donne null -> InvalidTypeException (HTTP 500)
     * au lieu d'un 422 avec « Le prénom est obligatoire. ». Test volontairement rouge.
     */
    public function testInscriptionRefuseePrenomEtNomVides(): void
    {
        $this->poster('/inscription', $this->donneesInscription(['firstName' => '', 'lastName' => '']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le prénom est obligatoire.');
        self::assertSelectorTextContains('body', 'Le nom est obligatoire.');
        self::assertNull($this->utilisateur('jimi@example.test'));
    }

    public function testLienAdministrationVisiblePourAdminSeulement(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $this->client->request('GET', '/');
        self::assertSelectorExists('a[href="/admin"]', 'Un admin doit voir le lien Administration.');

        $this->client->loginUser(UserFactory::createOne());
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('a[href="/admin"]', 'Un simple utilisateur ne doit pas voir le lien.');
    }

    public function testLienAdministrationAbsentPourVisiteur(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorNotExists('a[href="/admin"]');
    }

    private function bloquerEnBase(string $email): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $compte = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        \assert($compte instanceof User);
        $compte->setIsBlocked(true);
        $em->flush();
        $em->clear();
    }

    public function testCompteBloqueNePeutPasSeConnecter(): void
    {
        UserFactory::new()->bloque()->create(['email' => 'bloque@example.test']);

        $this->connecter('bloque@example.test');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-error', 'Ce compte est bloqué.');
        self::assertSelectorNotExists('button.btn-link');
    }

    public function testCompteBloqueAvecMauvaisMotDePasseAfficheIdentifiantsInvalides(): void
    {
        UserFactory::new()->bloque()->create(['email' => 'bloque@example.test']);

        $this->connecter('bloque@example.test', 'mauvais-mot-de-passe');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-error', 'Identifiants invalides.');
        self::assertSelectorTextNotContains('.alert-error', 'bloqué', 'Le blocage ne doit pas être révélé sans le bon mot de passe.');
    }

    public function testAdminRetrogradeEnUserEstDeconnecte(): void
    {
        UserFactory::new()->admin()->create(['email' => 'admin@example.test']);
        $this->connecter('admin@example.test');
        $this->client->followRedirect();
        self::assertSelectorExists('button.btn-link');

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $admin = $em->getRepository(User::class)->findOneBy(['email' => 'admin@example.test']);
        \assert($admin instanceof User);
        $admin->setRoles([]);
        $em->flush();
        $em->clear();

        $this->client->request('GET', '/');
        self::assertSelectorNotExists('button.btn-link', 'Une rétrogradation de rôle doit invalider la session ouverte.');
        self::assertSelectorExists('a[href="/connexion"]');
    }

    public function testVingtEtUniemeSoumissionInscriptionDepuisLaMemeIpRenvoie429(): void
    {
        $this->client->disableReboot();
        $service = self::getContainer()->get(UserRegistration::class);
        for ($i = 0; $i < 20; ++$i) {
            $service->registerAttempt('127.0.0.1');
        }

        $this->poster('/inscription', $this->donneesInscription(['email' => 'vingtunieme@example.test']));

        self::assertResponseStatusCodeSame(429);
        self::assertNull($this->utilisateur('vingtunieme@example.test'), 'Aucun compte ne doit être créé au-delà de la limite.');
    }

    public function testUtilisateurConnectePuisBloqueEstDeconnecte(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test']);
        $this->connecter('marie@example.test');
        $this->client->followRedirect();
        self::assertSelectorExists('button.btn-link');

        $this->bloquerEnBase('marie@example.test');

        $this->client->request('GET', '/');
        self::assertSelectorNotExists('button.btn-link', 'Un compte bloqué doit être déconnecté à la requête suivante.');
        self::assertSelectorExists('a[href="/connexion"]');
    }

    public function testCookieSeSouvenirDeMoiDUnCompteBloqueEstRefuse(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test']);
        $this->connecter('marie@example.test', UserFactory::MOT_DE_PASSE_DEMO, true);
        $this->bloquerEnBase('marie@example.test');
        $this->client->getCookieJar()->expire('MOCKSESSID');

        $this->client->request('GET', '/');

        self::assertSelectorNotExists('button.btn-link', 'Le cookie remember_me ne doit pas reconnecter un compte bloqué.');
    }

    /**
     * Le limiteur de test est en mémoire et réinitialisé par Symfony au début de chaque requête
     * (service_resetter) : on ne peut donc pas enchaîner 5 vraies requêtes échouées. On épuise le vrai
     * limiteur « identifiant + IP » au début de la requête suivante (écouteur kernel.request), puis on
     * vérifie que le pare-feu refuse même le bon mot de passe.
     */
    public function testTentativeAuDelaDeLaLimiteEstBloquee(): void
    {
        $this->client->disableReboot();
        UserFactory::createOne(['email' => 'marie@example.test']);
        $conteneur = self::getContainer();
        $conteneur->get('event_dispatcher')->addListener(
            \Symfony\Component\HttpKernel\KernelEvents::REQUEST,
            static function (\Symfony\Component\HttpKernel\Event\RequestEvent $evenement) use ($conteneur): void {
                $requete = $evenement->getRequest();
                $requete->attributes->set(\Symfony\Component\Security\Http\SecurityRequestAttributes::LAST_USERNAME, 'marie@example.test');
                for ($i = 0; $i < 5; ++$i) {
                    $conteneur->get('security.login_throttling.main.limiter')->consume($requete);
                }
            },
            1000,
        );

        $this->connecter('marie@example.test');
        $this->client->followRedirect();

        self::assertSelectorNotExists('button.btn-link', 'La 6e tentative ne doit pas aboutir, même avec le bon mot de passe.');
        self::assertSelectorTextNotContains('.alert-error', 'Identifiants invalides.');
        self::assertSelectorTextContains('.alert-error', 'tentatives');
    }

    public function testSixiemeInscriptionDepuisLaMemeIpRenvoie429(): void
    {
        $this->client->disableReboot();
        $service = self::getContainer()->get(UserRegistration::class);
        for ($i = 0; $i < 5; ++$i) {
            $donnees = new RegistrationData();
            $donnees->firstName = 'A';
            $donnees->lastName = 'B';
            $donnees->email = "user$i@example.test";
            $donnees->plainPassword = self::MOT_DE_PASSE_VALIDE;
            $service->register($donnees, '127.0.0.1');
        }

        $this->poster('/inscription', $this->donneesInscription(['email' => 'sixieme@example.test']));

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('body', "Trop d'inscriptions depuis votre adresse. Réessayez plus tard.");
        self::assertNull($this->utilisateur('sixieme@example.test'));
    }

    public function testInscriptionConcurrenteRenvoie422AvecErreurSurEmail(): void
    {
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        // Simule une inscription concurrente : après la validation, une autre requête insère le même email.
        $em->getEventManager()->addEventListener(\Doctrine\ORM\Events::prePersist, new class($em) {
            private bool $fait = false;

            public function __construct(private readonly EntityManagerInterface $em)
            {
            }

            public function prePersist(): void
            {
                if ($this->fait) {
                    return;
                }
                $this->fait = true;
                $this->em->getConnection()->executeStatement(
                    "INSERT INTO app_user (id, email, first_name, last_name, roles, password, is_blocked, created_at) VALUES (?, 'jimi@example.test', 'X', 'Y', '[]', 'h', 0, NOW())",
                    [\Symfony\Component\Uid\Uuid::v7()->toBinary()],
                );
            }
        });

        $this->poster('/inscription', $this->donneesInscription());

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un compte existe déjà avec cet email.');
    }

    public function testEmailAvecEspacesEtMajusculesEstNormalise(): void
    {
        $this->poster('/inscription', $this->donneesInscription(['email' => '  Foo@Example.COM ']));

        self::assertResponseRedirects('/');
        self::assertNotNull($this->utilisateur('foo@example.com'));
    }

    public function testAdminAnonymeEstRedirigeVersConnexion(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('http://localhost/connexion');
    }

    public function testAdminRefuseAUnRoleUser(): void
    {
        UserFactory::createOne(['email' => 'marie@example.test']);
        $this->connecter('marie@example.test');

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminRefuseAvecRememberMeSeul(): void
    {
        UserFactory::new()->admin()->create(['email' => 'admin@example.test']);
        $this->connecter('admin@example.test', UserFactory::MOT_DE_PASSE_DEMO, true);
        $this->client->getCookieJar()->expire('MOCKSESSID');

        $this->client->request('GET', '/admin');

        // Authentifié par le cookie seul (IS_AUTHENTICATED_REMEMBERED) : redirigé vers la connexion, pas d'accès.
        self::assertResponseRedirects('http://localhost/connexion');
    }

    public function testAdminAccessibleAUnAdminPleinementConnecte(): void
    {
        UserFactory::new()->admin()->create(['email' => 'admin@example.test']);
        $this->connecter('admin@example.test');

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Tableau de bord');
    }
}
