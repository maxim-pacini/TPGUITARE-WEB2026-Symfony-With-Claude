<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CreeCommandes;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Passerelle factice désactivée (`FAKE_PAYMENT_ENABLED=0`, cas de la production) : routes en 404.
 */
final class FakePaymentDesactiveeTest extends WebTestCase
{
    use CreeCommandes;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        // Le paramètre `%env(bool:FAKE_PAYMENT_ENABLED)%` est résolu à l'exécution : on le force avant le démarrage.
        putenv('FAKE_PAYMENT_ENABLED=0');
        $_ENV['FAKE_PAYMENT_ENABLED'] = $_SERVER['FAKE_PAYMENT_ENABLED'] = '0';
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        putenv('FAKE_PAYMENT_ENABLED=1');
        $_ENV['FAKE_PAYMENT_ENABLED'] = $_SERVER['FAKE_PAYMENT_ENABLED'] = '1';
        parent::tearDown();
    }

    /** @return iterable<string, array{string, string}> */
    public static function routes(): iterable
    {
        yield 'page' => ['GET', ''];
        yield 'succès' => ['POST', '/succes'];
        yield 'échec' => ['POST', '/echec'];
        yield 'abandon' => ['POST', '/abandon'];
    }

    #[DataProvider('routes')]
    public function testLesRoutesDeLaPasserelleFactriceRenvoient404(string $methode, string $suffixe): void
    {
        $user = UserFactory::createOne();
        $commande = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $this->client->loginUser($user);

        $this->client->request($methode, '/paiement-factice/'.$commande->getId()->toRfc4122().$suffixe, ['_token' => 'x']);

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeBoutonPayerAfficheUnMessageAuLieuDUne404(): void
    {
        $user = UserFactory::createOne();
        $commande = $this->creerCommande($user, [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $this->client->loginUser($user);
        $url = '/commande/'.$commande->getId()->toRfc4122();

        $this->client->request('GET', $url.'/payer');

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects($url);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'paiement est momentanément indisponible');
    }
}
