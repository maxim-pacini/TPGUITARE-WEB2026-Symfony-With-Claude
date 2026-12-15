<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Product;
use App\Enum\ProductCondition;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CreeCommandes;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Vich\UploaderBundle\Storage\StorageInterface;

final class AdminProduitsTest extends AdminWebTestCase
{
    use CreeCommandes;

    /** PNG valide de 1 x 1 pixel. */
    private const string PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private string $dossierTemporaire;

    /** @var list<string> fichiers téléversés à supprimer en fin de test */
    private array $fichiersTeleverses = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dossierTemporaire = sys_get_temp_dir().'/tests-admin-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->dossierTemporaire);
    }

    protected function tearDown(): void
    {
        // Vich écrit dans le dossier configuré (voir `vich_uploader.yaml`) : on retire tout ce que le test a créé.
        foreach ($this->fichiersTeleverses as $chemin) {
            (new Filesystem())->remove($chemin);
        }
        foreach ($this->em()->getRepository(Product::class)->findAll() as $produit) {
            if (null !== ($chemin = $this->cheminTeleverse($produit))) {
                (new Filesystem())->remove($chemin);
            }
        }
        (new Filesystem())->remove($this->dossierTemporaire);
        parent::tearDown();
    }

    private function cheminTeleverse(Product $produit): ?string
    {
        if (null === $produit->getImageFilename()) {
            return null;
        }

        return self::getContainer()->get(StorageInterface::class)->resolvePath($produit, 'imageFile');
    }

    private function creerFichier(string $nom, string $contenu): string
    {
        $chemin = $this->dossierTemporaire.'/'.$nom;
        file_put_contents($chemin, $contenu);

        return $chemin;
    }

    private function png(): string
    {
        return $this->creerFichier('guitare.png', (string) base64_decode(self::PNG_1X1, true));
    }

    /** @return list<Product> */
    private function produitsEnBase(): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(Product::class)->findAll();
    }

    private function champFichier(Form $formulaire): FileFormField
    {
        $champ = $formulaire['Product[imageFile][file]'];
        \assert($champ instanceof FileFormField);

        return $champ;
    }

    /**
     * @param array<string, mixed> $surcharge
     *
     * @return array<string, mixed>
     */
    private function valeursValides(int|string|null $categorie, array $surcharge = []): array
    {
        return $surcharge + [
            'Product[name]' => 'Fabrelli Sonata',
            'Product[category]' => (string) $categorie,
            'Product[priceInCents]' => '12,34',
            'Product[stock]' => '3',
            'Product[description]' => 'Une guitare de test.',
        ];
    }

    // --- Création -----------------------------------------------------------------------------

    public function testCreationAvecPrixEnEurosStockeDesCentimesEntiers(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/product/new', 'Product');

        $this->soumettre($formulaire, $this->valeursValides($categorie->getId()));

        self::assertResponseRedirects();
        $produits = $this->produitsEnBase();
        self::assertCount(1, $produits);
        self::assertSame(1234, $produits[0]->getPriceInCents(), 'Le prix « 12,34 » doit être stocké en 1234 centimes.');
        self::assertSame(3, $produits[0]->getStock());
        self::assertSame('Fabrelli Sonata', $produits[0]->getName());
        self::assertSame(1234, (int) $this->em()->getConnection()->fetchOne('SELECT price_in_cents FROM product'));
    }

    /** @return iterable<string, array{string, int}> */
    public static function prix(): iterable
    {
        yield '19,99' => ['19,99', 1999];
        yield '0,29 (piège des flottants)' => ['0,29', 29];
        yield '1.10 avec point' => ['1.10', 110];
        yield '1500' => ['1500', 150000];
        yield '0,07' => ['0,07', 7];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('prix')]
    public function testLePrixSaisiNEstJamaisArrondiEnFlottant(string $saisie, int $attendu): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/product/new', 'Product');

        $this->soumettre($formulaire, $this->valeursValides($categorie->getId(), ['Product[priceInCents]' => $saisie]));

        self::assertResponseRedirects();
        self::assertSame($attendu, $this->produitsEnBase()[0]->getPriceInCents());
    }

    public function testCreationAvecChampsVidesRenvoie422(): void
    {
        CategoryFactory::createOne();
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/product/new', 'Product');

        $this->soumettre($formulaire, ['Product[name]' => '', 'Product[priceInCents]' => '', 'Product[stock]' => '']);

        self::assertResponseStatusCodeSame(422, 'Des champs vides doivent produire une erreur de validation, pas une 500.');
        self::assertSame([], $this->produitsEnBase());
    }

    public function testCreationVintageSansAnneeRenvoie422(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/product/new', 'Product');

        $this->soumettre($formulaire, $this->valeursValides($categorie->getId(), ['Product[condition]' => '2']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'obligatoire pour un instrument vintage');
        self::assertSame([], $this->produitsEnBase());
    }

    public function testCreationVintageAvecAnneeEstAcceptee(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/product/new', 'Product');

        $this->soumettre($formulaire, $this->valeursValides($categorie->getId(), ['Product[condition]' => '2', 'Product[manufactureYear]' => '1962']));

        self::assertResponseRedirects();
        $produit = $this->produitsEnBase()[0];
        self::assertSame(ProductCondition::Vintage, $produit->getCondition());
        self::assertSame(1962, $produit->getManufactureYear());
    }

    public function testCreationPrixNulOuNegatifEstRefuse(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();

        foreach (['0', '-5'] as $prix) {
            $formulaire = $this->formulaire('/admin/product/new', 'Product');
            $this->soumettre($formulaire, $this->valeursValides($categorie->getId(), ['Product[priceInCents]' => $prix]));
            self::assertResponseStatusCodeSame(422, \sprintf('Le prix « %s » doit être refusé.', $prix));
        }
        self::assertSame([], $this->produitsEnBase());
    }

    public function testSansAucuneCategorieLaCreationRedirigeAvecUnMessage(): void
    {
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/product/new');

        self::assertResponseRedirects();
        self::assertStringContainsString('/admin/category', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertStringContainsString('Créez d\'abord une catégorie', $this->texteApresRedirection());
    }

    // --- Images ---------------------------------------------------------------------------------

    public function testUploadDUnPngValideGenereUnNomEtEcritLeFichier(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/product/new', 'Product');
        $this->champFichier($formulaire)->upload($this->png());

        $this->soumettre($formulaire, $this->valeursValides($categorie->getId()));

        self::assertResponseRedirects();
        $produit = $this->produitsEnBase()[0];
        self::assertNotNull($produit->getImageFilename(), 'Le nom de fichier doit être enregistré.');
        self::assertNotSame('guitare.png', $produit->getImageFilename(), 'Le nom envoyé ne doit pas être conservé (nom généré).');
        self::assertMatchesRegularExpression('/^[a-z0-9.]+\.png$/', $produit->getImageFilename());
        $chemin = $this->cheminTeleverse($produit);
        self::assertNotNull($chemin);
        self::assertFileExists($chemin, 'Le fichier doit être écrit sur le disque.');
        $this->fichiersTeleverses[] = $chemin;
    }

    public function testUploadDUnFauxFichierPhpEstRefuse(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/product/new', 'Product');
        // Extension d'image, contenu PHP : seul le type réel compte.
        $this->champFichier($formulaire)->upload($this->creerFichier('faux.png', '<?php echo "pwned";'));

        $this->soumettre($formulaire, $this->valeursValides($categorie->getId()));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invalid-feedback, .form-error-message, .alert-danger', 'Une erreur de formulaire doit s\'afficher.');
        self::assertSame([], $this->produitsEnBase(), 'Aucun produit ne doit être créé avec un fichier invalide.');
    }

    public function testUploadDUnFichierDeTypeNonImageEstRefuse(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/product/new', 'Product');
        $this->champFichier($formulaire)->upload($this->creerFichier('script.php', '<?php echo "pwned";'));

        $this->soumettre($formulaire, $this->valeursValides($categorie->getId()));

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->produitsEnBase());
    }

    public function testUploadDUneImageDePlusDeCinqMoEstRefuse(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();
        $formulaire = $this->formulaire('/admin/product/new', 'Product');
        // PNG valide suivi de 5,5 Mo : le décodeur s'arrête à la fin du flux, seule la taille dépasse.
        $this->champFichier($formulaire)->upload($this->creerFichier('grosse.png', (string) base64_decode(self::PNG_1X1, true).str_repeat("\0", 5_500_000)));

        $this->soumettre($formulaire, $this->valeursValides($categorie->getId()));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invalid-feedback, .form-error-message, .alert-danger');
        self::assertSame([], $this->produitsEnBase());
    }

    // --- Suppression ----------------------------------------------------------------------------

    public function testSuppressionDUnProduitCommandeConserveLaLigneEtMetLeLienANull(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Fabrelli Sonata', 'priceInCents' => 45000, 'stock' => 5, 'imageFilename' => 'fabrelli.jpg']);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]], ['pay']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', '/admin/product');
        $jeton = (string) $crawler->filter('#action-confirmation-form input[name="token"]')->attr('value');

        $this->poster('/admin/product/'.$produit->getId()->toRfc4122().'/delete', ['token' => $jeton]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $connexion = $this->em()->getConnection();
        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM product'), 'Le produit doit être supprimé.');
        $ligne = $connexion->fetchAssociative('SELECT * FROM order_item WHERE order_id = ?', [$commande->getId()->toBinary()]);
        self::assertIsArray($ligne, 'La ligne de commande doit être conservée.');
        self::assertNull($ligne['product_id'], 'Le lien vers le produit doit passer à NULL.');
        self::assertSame('Fabrelli Sonata', $ligne['product_name'], 'Le nom figé doit être conservé.');
        self::assertSame(45000, (int) $ligne['unit_price_in_cents'], 'Le prix figé doit être conservé.');
        self::assertSame(2, (int) $ligne['quantity']);
        self::assertSame(90000, (int) $connexion->fetchOne('SELECT total_in_cents FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]));
    }

    public function testSuppressionSansJetonNeSupprimeRien(): void
    {
        $produit = ProductFactory::createOne();
        $this->connecterAdmin();

        $this->poster('/admin/product/'.$produit->getId()->toRfc4122().'/delete');

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
        self::assertCount(1, $this->produitsEnBase());
    }

    // --- Liste -----------------------------------------------------------------------------------

    public function testLaListeAfficheLesProduitsEtLeFormulaireDeModificationSEnregistre(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Ancien nom', 'priceInCents' => 1999, 'stock' => 4]);
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/product');
        self::assertSelectorTextContains('body', 'Ancien nom');
        self::assertSelectorTextContains('body', '19,99');

        $formulaire = $this->formulaire('/admin/product/'.$produit->getId()->toRfc4122().'/edit', 'Product');
        $this->soumettre($formulaire, ['Product[name]' => 'Nouveau nom', 'Product[priceInCents]' => '25,50']);

        self::assertResponseRedirects();
        $modifie = $this->produitsEnBase()[0];
        self::assertSame('Nouveau nom', $modifie->getName());
        self::assertSame(2550, $modifie->getPriceInCents());
        self::assertSame(4, $modifie->getStock(), 'Le stock ne doit pas changer.');
    }

    // --- Stock : formulaire, ajustement sous verrou, bornes --------------------------------------

    private function urlProduit(Product $produit, string $suffixe = ''): string
    {
        return '/admin/product/'.$produit->getId()->toRfc4122().$suffixe;
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    public function testLeStockEstAbsentDuFormulaireDEditionMaisPresentALaCreation(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);
        $this->connecterAdmin();

        $edition = $this->formulaire($this->urlProduit($produit, '/edit'), 'Product');
        self::assertFalse($edition->has('Product[stock]'), 'Le stock ne doit pas être modifiable en édition.');

        $creation = $this->formulaire('/admin/product/new', 'Product');
        self::assertTrue($creation->has('Product[stock]'));
    }

    public function testUneEditionForgeeNeModifiePasLeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);
        $this->connecterAdmin();
        $formulaire = $this->formulaire($this->urlProduit($produit, '/edit'), 'Product');
        $donnees = $formulaire->getPhpValues();
        $donnees['Product']['stock'] = '999';
        $donnees['ea']['newForm']['btn'] = 'saveAndReturn';

        $this->client->request('POST', $formulaire->getUri(), $donnees, [], ['HTTP_ORIGIN' => self::ORIGINE]);

        self::assertSame(4, $this->stockEnBase($produit));
    }

    /** Soumet le petit formulaire d'ajustement du détail ; `$jeton` null = jeton du formulaire. */
    private function ajuster(Product $produit, string $delta, ?string $jeton = null): string
    {
        $crawler = $this->client->request('GET', $this->urlProduit($produit));
        self::assertResponseIsSuccessful();
        $champ = $crawler->filter('form input[name="delta"]');
        self::assertCount(1, $champ, 'Le formulaire d\'ajustement doit être présent sur le détail.');
        $jetonForm = $crawler->filter('form input[name="delta"]')->ancestors()->filter('input[name="_token"]')->attr('value');

        $this->poster($this->urlProduit($produit, '/adjust-stock'), ['delta' => $delta, '_token' => $jeton ?? $jetonForm]);

        return $this->texteApresRedirection();
    }

    public function testLAjustementDuStockAvecJetonFonctionneEtAnnonceLesValeurs(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Stock test', 'stock' => 4]);
        $this->connecterAdmin();

        $texte = $this->ajuster($produit, '+5');
        self::assertStringContainsString('Stock de « Stock test » ajusté de 4 à 9.', $texte);
        self::assertSame(9, $this->stockEnBase($produit));

        $texte = $this->ajuster($produit, '-9');
        self::assertStringContainsString('ajusté de 9 à 0.', $texte);
        self::assertSame(0, $this->stockEnBase($produit));
    }

    public function testLAjustementSansJetonOuAvecJetonForgeEstRefuse(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);
        $this->connecterAdmin();

        $texte = $this->ajuster($produit, '5', 'jeton-forge');
        self::assertStringContainsString('Jeton de sécurité invalide', $texte);

        $this->poster($this->urlProduit($produit, '/adjust-stock'), ['delta' => '5']);
        self::assertResponseRedirects();

        self::assertSame(4, $this->stockEnBase($produit));
    }

    public function testUnAjustementQuiRendraitLeStockNegatifOuInvalideEstRefuse(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);
        $this->connecterAdmin();

        self::assertStringContainsString('négatif', $this->ajuster($produit, '-4'));
        self::assertStringContainsString('Ajustement invalide', $this->ajuster($produit, 'abc'));
        self::assertStringContainsString('Ajustement invalide', $this->ajuster($produit, '1.5'));
        self::assertStringContainsString('non nul', $this->ajuster($produit, '0'));
        self::assertSame(3, $this->stockEnBase($produit));
    }

    public function testLAjustementDuStockEstReserveAuxAdministrateurs(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);
        $this->connecterClient();

        $this->poster($this->urlProduit($produit, '/adjust-stock'), ['delta' => '5', '_token' => 'x']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(3, $this->stockEnBase($produit));
    }

    public function testPrixEtStockTropGrandsRenvoient422SansErreur500(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();

        $formulaire = $this->formulaire('/admin/product/new', 'Product');
        $this->soumettre($formulaire, $this->valeursValides($categorie->getId(), ['Product[priceInCents]' => '99999999999']));
        self::assertResponseStatusCodeSame(422);

        $formulaire = $this->formulaire('/admin/product/new', 'Product');
        $this->soumettre($formulaire, $this->valeursValides($categorie->getId(), ['Product[stock]' => '99999999999']));
        self::assertResponseStatusCodeSame(422);

        self::assertSame([], $this->produitsEnBase());
    }

    public function testUneImageAuxDimensionsExcessivesEstRefusee(): void
    {
        $categorie = CategoryFactory::createOne();
        $this->connecterAdmin();
        $image = imagecreate(6001, 1);
        self::assertNotFalse($image);
        imagecolorallocate($image, 255, 255, 255);
        $chemin = $this->dossierTemporaire.'/large.png';
        imagepng($image, $chemin);
        $formulaire = $this->formulaire('/admin/product/new', 'Product');
        $this->champFichier($formulaire)->upload($chemin);

        $this->soumettre($formulaire, $this->valeursValides($categorie->getId()));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'trop large');
        self::assertSame([], $this->produitsEnBase());
    }
}
