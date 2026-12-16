<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Factory\UserFactory;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

final class AdminComptesTest extends AdminWebTestCase
{
    private function url(User $compte, string $suffixe = ''): string
    {
        return '/admin/user/'.$compte->getId()->toRfc4122().$suffixe;
    }

    /** @return array<string, mixed>|false */
    private function compteEnBase(User $compte): array|false
    {
        return $this->em()->getConnection()->fetchAssociative('SELECT * FROM app_user WHERE id = ?', [$compte->getId()->toBinary()]);
    }

    /** Tente une connexion par le formulaire, sans session préalable. */
    private function seConnecter(string $email): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('POST', '/connexion', [
            '_username' => $email,
            '_password' => UserFactory::MOT_DE_PASSE_DEMO,
            '_csrf_token' => 'csrf-token',
        ], [], ['HTTP_ORIGIN' => self::ORIGINE]);
    }

    private function estConnecte(): bool
    {
        $this->client->request('GET', '/mes-commandes');

        return 200 === $this->client->getResponse()->getStatusCode();
    }

    public function testLaListeEtLeDetailAffichentLesComptes(): void
    {
        $compte = UserFactory::createOne(['email' => 'camille@example.test', 'firstName' => 'Camille', 'lastName' => 'Durand']);
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/user');
        self::assertSelectorTextContains('body', 'camille@example.test');

        $this->client->request('GET', $this->url($compte));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Camille');
        self::assertSelectorTextContains('body', 'Durand');
    }

    public function testBloquerUnAutreCompteRefuseSaConnexionEnsuite(): void
    {
        $cible = UserFactory::createOne(['email' => 'cible@example.test']);
        $this->connecterAdmin();
        $formulaire = $this->formulaire($this->url($cible, '/edit'), 'User');
        $case = $formulaire['User[isBlocked]'];
        \assert($case instanceof ChoiceFormField);
        $case->tick();

        $this->soumettre($formulaire);

        self::assertResponseRedirects();
        self::assertSame(1, (int) ($this->compteEnBase($cible)['is_blocked'] ?? 0), 'Le compte doit être bloqué en base.');

        $this->seConnecter('cible@example.test');
        self::assertFalse($this->estConnecte(), 'Un compte bloqué ne doit pas pouvoir se connecter.');
    }

    public function testDebloquerUnCompteLuiRendLAcces(): void
    {
        $cible = UserFactory::new()->bloque()->create(['email' => 'cible@example.test']);
        $this->connecterAdmin();
        $formulaire = $this->formulaire($this->url($cible, '/edit'), 'User');
        $case = $formulaire['User[isBlocked]'];
        \assert($case instanceof ChoiceFormField);
        $case->untick();

        $this->soumettre($formulaire);

        self::assertResponseRedirects();
        self::assertSame(0, (int) ($this->compteEnBase($cible)['is_blocked'] ?? 1));
        $this->seConnecter('cible@example.test');
        self::assertTrue($this->estConnecte(), 'Le compte débloqué doit pouvoir se connecter.');
    }

    public function testUnAdministrateurNePeutPasBloquerSonPropreCompte(): void
    {
        $admin = $this->connecterAdmin();
        $formulaire = $this->formulaire($this->url($admin, '/edit'), 'User');
        $case = $formulaire['User[isBlocked]'];
        \assert($case instanceof ChoiceFormField);
        $case->tick();

        $this->soumettre($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Vous ne pouvez pas bloquer votre propre compte');
        self::assertSame(0, (int) ($this->compteEnBase($admin)['is_blocked'] ?? 1), 'Le compte ne doit pas être bloqué en base.');

        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful('L\'administrateur ne doit pas avoir été déconnecté.');
    }

    public function testCreationSuppressionEtSuppressionEnMasseSontInterdites(): void
    {
        $compte = UserFactory::createOne();
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/user/new');
        self::assertResponseStatusCodeSame(403, 'La création de compte est désactivée.');

        $this->poster($this->url($compte, '/delete'));
        self::assertResponseStatusCodeSame(403, 'La suppression de compte est désactivée.');

        $this->poster('/admin/user/batch-delete', [
            'batchActionName' => 'batchDelete',
            'entityFqcn' => User::class,
            'batchActionCsrfToken' => 'jeton-forge',
            'batchActionEntityIds' => [$compte->getId()->toRfc4122()],
        ]);
        self::assertResponseStatusCodeSame(403, 'La suppression en masse est désactivée.');

        self::assertNotFalse($this->compteEnBase($compte), 'Le compte doit être conservé.');
    }

    public function testLeFormulaireNeContientQueLaCaseBloque(): void
    {
        $compte = UserFactory::createOne();
        $this->connecterAdmin();

        $formulaire = $this->formulaire($this->url($compte, '/edit'), 'User');

        $champs = array_values(array_filter(
            array_keys($formulaire->all()),
            static fn (string $nom): bool => !str_ends_with($nom, '[_token]'),
        ));
        self::assertSame(['User[isBlocked]'], $champs, 'Ni rôles, ni mot de passe, ni email dans le formulaire.');
    }

    public function testRolesMotDePasseEtEmailForgesSontIgnoresOuRefuses(): void
    {
        $cible = UserFactory::createOne(['email' => 'cible@example.test']);
        $avant = $this->compteEnBase($cible);
        $this->connecterAdmin();
        $formulaire = $this->formulaire($this->url($cible, '/edit'), 'User');
        $donnees = $formulaire->getPhpValues();
        $donnees['User']['roles'] = ['ROLE_ADMIN'];
        $donnees['User']['password'] = 'pirate-2000';
        $donnees['User']['email'] = 'pirate@example.test';
        $donnees['ea']['newForm']['btn'] = 'saveAndReturn';

        $this->client->request('POST', $formulaire->getUri(), $donnees, [], ['HTTP_ORIGIN' => self::ORIGINE]);

        $apres = $this->compteEnBase($cible);
        self::assertIsArray($avant);
        self::assertIsArray($apres);
        self::assertSame($avant['roles'], $apres['roles'], 'Les rôles ne doivent pas changer.');
        self::assertSame($avant['password'], $apres['password'], 'Le mot de passe ne doit pas changer.');
        self::assertSame('cible@example.test', $apres['email'], 'L\'email ne doit pas changer.');
    }

    public function testLaListeNAffichePasDInterrupteurDeBlocage(): void
    {
        UserFactory::createOne();
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/user');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.form-switch input[type="checkbox"], input.form-check-input[role="switch"]');
    }

    public function testUpdateEntityRefuseLAutoBlocageMemeSansPasserParLeFormulaire(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $securite = $this->createStub(\Symfony\Bundle\SecurityBundle\Security::class);
        $securite->method('getUser')->willReturn($admin);
        $controleur = new \App\Controller\Admin\UserCrudController($securite);
        $em = $this->createMock(\Doctrine\ORM\EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');
        $em->expects(self::once())->method('refresh')->with($admin);

        $admin->setIsBlocked(true);

        $this->expectException(\DomainException::class);
        $controleur->updateEntity($em, $admin);
    }

    public function testUpdateEntityAutoriseLeBlocageDUnAutreCompte(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $autre = UserFactory::createOne();
        $securite = $this->createStub(\Symfony\Bundle\SecurityBundle\Security::class);
        $securite->method('getUser')->willReturn($admin);
        $controleur = new \App\Controller\Admin\UserCrudController($securite);
        $em = $this->createMock(\Doctrine\ORM\EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        $autre->setIsBlocked(true);
        $controleur->updateEntity($em, $autre);
    }
}
