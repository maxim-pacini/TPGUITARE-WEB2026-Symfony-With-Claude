<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\ProductCondition;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\PaymentProcessor;
use App\Service\Order\OrderCreator;
use App\Service\Order\OrderLine;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Story;

/**
 * Données de démo de la boutique de guitares (fixtures et tests).
 *
 * Les commandes de démo de `client@demo.test` passent par `OrderCreator` (référence, lignes figées,
 * transition `checkout`) puis par le workflow `order_process` : le statut n'est jamais forcé.
 * Le paiement et le remboursement passent par `PaymentProcessor` : le stock des accessoires concernés
 * (gros stock) est donc décrémenté, puis remis en place pour la commande remboursée depuis `paid`.
 */
final class AppStory extends Story
{
    public const string PREFIXE_IMAGE = 'demo-';

    private const array CATEGORIES = [
        'electriques' => 'Électriques',
        'acoustiques' => 'Acoustiques',
        'classiques' => 'Classiques',
        'basses' => 'Basses',
        'accessoires' => 'Accessoires',
    ];

    /**
     * [catégorie, nom, prix en centimes, stock, image source (fixtures/images, sans extension) ou null, description,
     *  marque fictive, état, année de fabrication ou null (obligatoire si vintage), gaucher, nombre de cordes ou null].
     *
     * @var list<array{0: string, 1: string, 2: int, 3: int, 4: ?string, 5: string, 6: string, 7: ProductCondition, 8: ?int, 9: bool, 10: ?int}>
     */
    private const array PRODUITS = [
        ['electriques', 'Stratus Standard 1998', 189000, 1, 'electrique-strat-sunburst', 'Guitare électrique double coupe, trois micros simples, vernis d\'origine. Instrument d\'occasion en très bon état, révisé en atelier.', 'Marlowe', ProductCondition::Used, 1998, false, 6],
        ['electriques', 'Stratus Vintage 1962 Reissue', 349000, 1, 'electrique-strat-sunburst', 'Réédition fidèle d\'un modèle des années 60 : manche en érable, finition sunburst patinée. Pièce de collection.', 'Marlowe', ProductCondition::New, null, false, 6],
        ['electriques', 'Lespaul Custom Noir', 279900, 2, 'electrique-single-cut-cerise', 'Corps en acajou, table érable, deux humbuckers chauds. Sustain généreux pour le blues et le rock.', 'Valcourt', ProductCondition::New, null, false, 6],
        ['electriques', 'Telecast Série Atelier', 129900, 4, 'electrique-tele-blonde', 'Simple coupe aux micros claquants, idéale pour le country et le funk. Livrée avec housse.', 'Marlowe', ProductCondition::New, null, false, 6],
        ['electriques', 'Offset Jazzline', 99900, 6, 'electrique-tele-blonde', 'Corps asymétrique, vibrato flottant, sonorité surf et indie. Bon rapport qualité-prix.', 'Fabrelli', ProductCondition::New, null, true, 6],
        ['electriques', 'Demi-caisse Jazz 335', 215000, 0, 'electrique-demi-caisse', 'Demi-caisse à double pan coupé, rondeur jazzy et chaleur. Actuellement en rupture, réassort prévu.', 'Valcourt', ProductCondition::New, null, false, 6],
        ['electriques', 'Prototype Luthier n°7 (1974)', 890000, 1, null, 'Pièce unique d\'un luthier indépendant, un seul exemplaire connu. Certificat d\'authenticité fourni.', 'Atelier Brisemont', ProductCondition::Vintage, 1974, false, 6],
        ['electriques', 'Guitare d\'initiation Rock Starter', 24900, 15, 'electrique-single-cut-cerise', 'Pack débutant : guitare, housse et accordeur. Facile à jouer, parfaite pour les premiers accords.', 'Sonoris', ProductCondition::New, null, false, 6],
        ['acoustiques', 'Dreadnought Folk D-28', 159000, 3, 'acoustique-dreadnought', 'Table épicéa massif, fond et éclisses en palissandre. Grave puissant et aigus cristallins.', 'Brisemont', ProductCondition::New, null, true, 6],
        ['acoustiques', 'Auditorium Grand Concert', 119000, 5, 'acoustique-auditorium', 'Format confortable avec pan coupé et électronique intégrée, prête pour la scène.', 'Brisemont', ProductCondition::New, null, false, 6],
        ['acoustiques', 'Parlor Antique 1931', 520000, 1, 'acoustique-dreadnought', 'Petite guitare de salon des années 30, bois ancien, son boisé et intime. Pièce de collectionneur.', 'Brisemont', ProductCondition::Vintage, 1931, false, 6],
        ['acoustiques', 'Folk Voyage Compacte', 34900, 12, 'acoustique-auditorium', 'Format réduit pour la route, livrée avec sac de transport rembourré.', 'Sonoris', ProductCondition::New, null, false, 6],
        ['acoustiques', 'Douze cordes Americana', 89900, 2, 'acoustique-dreadnought', 'Douze cordes au son cristallin, table en cèdre rouge. Idéale pour l\'accompagnement.', 'Fabrelli', ProductCondition::New, null, false, 12],
        ['acoustiques', 'Jumbo Électro-acoustique Prestige', 149000, 0, null, 'Jumbo à préampli intégré et accordeur. Rupture de stock temporaire.', 'Valcourt', ProductCondition::New, null, false, 6],
        ['classiques', 'Classique Concert Cèdre', 74900, 5, 'guitare-classique', 'Table en cèdre massif, manche acajou, cordes nylon. Sonorité ronde pour le répertoire classique.', 'Ostinato', ProductCondition::New, null, false, 6],
        ['classiques', 'Flamenca Blanca Tradition', 98000, 2, 'guitare-classique', 'Cyprès blond et table épicéa, action basse, attaque sèche propre au flamenco.', 'Ostinato', ProductCondition::New, null, false, 6],
        ['classiques', 'Classique Étude 3/4', 17900, 18, 'guitare-classique', 'Format 3/4 pour les jeunes élèves, finition mate, cordes nylon tension normale.', 'Sonoris', ProductCondition::New, null, false, 6],
        ['classiques', 'Maître luthier Séville 1968', 640000, 1, 'guitare-classique', 'Guitare de concert d\'un atelier andalou, vernis à la gomme-laque. Instrument rare, très recherché.', 'Atelier Ostinato', ProductCondition::Vintage, 1968, false, 6],
        ['basses', 'Basse Précision 4 cordes', 109900, 3, 'basse', 'Basse quatre cordes au son rond et massif, manche érable, micro split-coil.', 'Marlowe', ProductCondition::New, null, false, 4],
        ['basses', 'Basse Jazz 5 cordes', 134900, 2, 'basse', 'Cinq cordes polyvalente, deux micros simples, grande étendue dans le grave.', 'Marlowe', ProductCondition::New, null, false, 5],
        ['basses', 'Basse Fretless Collection 1979', 295000, 1, 'basse', 'Basse sans frettes à la sonorité chantante, patine d\'époque, entretenue par un luthier.', 'Fabrelli', ProductCondition::Vintage, 1979, false, 4],
        ['basses', 'Basse Starter Studio', 28900, 9, 'basse', 'Basse d\'initiation légère, parfaite pour débuter la basse électrique.', 'Sonoris', ProductCondition::New, null, false, 4],
        ['accessoires', 'Médiators Medium (sachet de 12)', 590, 120, 'mediators', 'Douze médiators en celluloïd, épaisseur 0,73 mm, coloris assortis.', 'Plectra', ProductCondition::New, null, false, null],
        ['accessoires', 'Médiators Jazz Lourds (sachet de 6)', 790, 80, 'mediators', 'Médiators de petite taille et épais (1,5 mm) pour une précision de jeu maximale.', 'Plectra', ProductCondition::New, null, false, null],
        ['accessoires', 'Jeu de cordes électrique 010-046', 990, 60, null, 'Jeu de six cordes nickelées, tirant normal, son équilibré.', 'Cordelia', ProductCondition::New, null, false, 6],
        ['accessoires', 'Jeu de cordes acoustique 012-053', 1290, 45, null, 'Cordes bronze phosphoreux, brillant et durable.', 'Cordelia', ProductCondition::New, null, false, 6],
        ['accessoires', 'Câble jack instrument 6 m', 1990, 35, 'accessoire-cable', 'Câble blindé jack droit/coudé, gaine textile résistante.', 'Sonoris', ProductCondition::New, null, false, null],
        ['accessoires', 'Accordeur à pince chromatique', 1490, 50, null, 'Accordeur à pince compact, écran couleur lisible sur scène.', 'Sonoris', ProductCondition::New, null, false, null],
        ['accessoires', 'Sangle cuir vieilli', 3490, 14, null, 'Sangle en cuir véritable, largeur 7 cm, réglable, avec ancrages de sécurité.', 'Cordelia', ProductCondition::New, null, false, null],
        ['accessoires', 'Capodastre à came', 2290, 1, null, 'Capodastre acier à fermeture rapide, adapté aux manches électriques et acoustiques.', 'Ostinato', ProductCondition::New, null, false, null],
        ['accessoires', 'Housse rembourrée 20 mm', 5900, 22, null, 'Housse pour guitare électrique, deux poches et bretelles dorsales.', 'Sonoris', ProductCondition::New, null, false, null],
        ['accessoires', 'Pédale d\'overdrive Chaleur', 12900, 8, null, 'Pédale d\'overdrive à trois réglages, grain chaud pour le blues et le rock.', 'Fabrelli', ProductCondition::New, null, false, null],
        ['accessoires', 'Pédale de délai Écho Analogique', 18900, 0, null, 'Délai analogique aux répétitions chaudes, jusqu\'à 600 ms. Rupture de stock.', 'Fabrelli', ProductCondition::New, null, false, null],
        ['accessoires', 'Support de guitare en bois', 4500, 7, null, 'Support en hêtre massif, patins en feutre pour préserver le vernis.', 'Ostinato', ProductCondition::New, null, false, null],
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%app.demo_uploads_dir%')]
        private readonly string $dossierUploads,
        private readonly Filesystem $filesystem,
        private readonly OrderCreator $orderCreator,
        private readonly PaymentProcessor $paymentProcessor,
        private readonly WorkflowInterface $orderProcessStateMachine,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function build(): void
    {
        $this->nettoyerImagesDemo();

        $categories = [];
        /** @var array<string, Product> $produits */
        $produits = [];
        foreach (self::CATEGORIES as $slug => $nom) {
            /** @var Category $categorie */
            $categorie = CategoryFactory::createOne(['name' => $nom, 'slug' => $slug]);
            $categories[$slug] = $categorie;
        }

        foreach (self::PRODUITS as [$slugCategorie, $nom, $prixEnCentimes, $stock, $image, $description, $marque, $etat, $annee, $gaucher, $cordes]) {
            $produits[$nom] = ProductFactory::createOne([
                'name' => $nom,
                'description' => $description,
                'priceInCents' => $prixEnCentimes,
                'stock' => $stock,
                'category' => $categories[$slugCategorie],
                'brand' => $marque,
                'condition' => $etat,
                'manufactureYear' => $annee,
                'leftHanded' => $gaucher,
                'stringCount' => $cordes,
                'imageFilename' => null === $image ? null : $this->installerImage($image),
            ]);
        }

        UserFactory::new()->admin()->create([
            'email' => 'admin@demo.test',
            'firstName' => 'Alice',
            'lastName' => 'Administratrice',
        ]);
        /** @var User $client */
        $client = UserFactory::createOne([
            'email' => 'client@demo.test',
            'firstName' => 'Camille',
            'lastName' => 'Cliente',
        ]);
        UserFactory::createMany(5);

        $this->creerCommandesDemo($client, $produits);
    }

    /**
     * Cinq commandes couvrant les statuts : en attente, payée, expédiée, annulée, remboursée.
     * Toutes sont créées par OrderCreator puis amenées à leur statut par le workflow.
     *
     * @param array<string, Product> $produits produits indexés par nom
     */
    private function creerCommandesDemo(User $client, array $produits): void
    {
        $mediators = $produits['Médiators Medium (sachet de 12)'];
        $jazz = $produits['Médiators Jazz Lourds (sachet de 6)'];
        $cordes = $produits['Jeu de cordes électrique 010-046'];
        $cable = $produits['Câble jack instrument 6 m'];
        $accordeur = $produits['Accordeur à pince chromatique'];

        // [lignes, transitions à appliquer après `checkout`]
        $scenarios = [
            [[new OrderLine($mediators, 2), new OrderLine($cordes, 1)], []],
            [[new OrderLine($cable, 1)], ['pay']],
            [[new OrderLine($cordes, 2), new OrderLine($accordeur, 1)], ['pay', 'ship']],
            [[new OrderLine($jazz, 3)], ['cancel']],
            [[new OrderLine($accordeur, 2), new OrderLine($mediators, 1)], ['pay', 'refund']],
        ];

        foreach ($scenarios as [$lignes, $transitions]) {
            $commande = $this->orderCreator->create($client, $lignes);
            foreach ($transitions as $transition) {
                // `pay` et `refund` ne passent que par le processeur (verrou, stock, email : M2).
                match ($transition) {
                    'pay' => $this->paymentProcessor->pay($commande),
                    'refund' => $this->paymentProcessor->refund($commande),
                    default => $this->orderProcessStateMachine->apply($commande, $transition),
                };
            }
        }
        $this->entityManager->flush();
    }

    /**
     * Copie une image de démo versionnée vers le dossier d'uploads sous un nom unique préfixé.
     * Retourne le nom de fichier à stocker dans `imageFilename`.
     */
    private function installerImage(string $source): string
    {
        // La source est fournie sans extension : photo WebP si elle existe, sinon silhouette JPEG.
        $extension = is_file(\sprintf('%s/fixtures/images/%s.webp', $this->projectDir, $source)) ? 'webp' : 'jpg';
        $fichierSource = \sprintf('%s/fixtures/images/%s.%s', $this->projectDir, $source, $extension);
        $nom = \sprintf('%s%s.%s', self::PREFIXE_IMAGE, bin2hex(random_bytes(8)), $extension);

        $this->filesystem->copy($fichierSource, $this->dossierUploads().'/'.$nom);

        return $nom;
    }

    /**
     * Supprime uniquement les images créées par les fixtures précédentes (préfixe `demo-`).
     */
    private function nettoyerImagesDemo(): void
    {
        $this->filesystem->mkdir($this->dossierUploads());

        foreach (glob($this->dossierUploads().'/'.self::PREFIXE_IMAGE.'*') ?: [] as $fichier) {
            $this->filesystem->remove($fichier);
        }
    }

    private function dossierUploads(): string
    {
        return $this->dossierUploads;
    }
}
