<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Category;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Story;

/**
 * Données de démo de la boutique de guitares (fixtures et tests).
 *
 * Aucune commande n'est créée ici : le workflow `order_process` n'existe qu'à l'étape 9 et
 * le statut d'une commande ne doit jamais être forcé. Les commandes de démo viendront alors.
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
     * [catégorie, nom, prix en centimes, stock, image source (fixtures/images, sans extension) ou null, description]
     *
     * @var list<array{0: string, 1: string, 2: int, 3: int, 4: ?string, 5: string}>
     */
    private const array PRODUITS = [
        ['electriques', 'Stratus Standard 1998', 189000, 1, 'guitare-electrique-rouge', 'Guitare électrique double coupe, trois micros simples, vernis d\'origine. Instrument d\'occasion en très bon état, révisé en atelier.'],
        ['electriques', 'Stratus Vintage 1962 Reissue', 349000, 1, 'guitare-electrique-sunburst', 'Réédition fidèle d\'un modèle des années 60 : manche en érable, finition sunburst patinée. Pièce de collection.'],
        ['electriques', 'Lespaul Custom Noir', 279900, 2, 'guitare-electrique-rouge', 'Corps en acajou, table érable, deux humbuckers chauds. Sustain généreux pour le blues et le rock.'],
        ['electriques', 'Telecast Série Atelier', 129900, 4, 'guitare-electrique-sunburst', 'Simple coupe aux micros claquants, idéale pour le country et le funk. Livrée avec housse.'],
        ['electriques', 'Offset Jazzline', 99900, 6, 'guitare-electrique-rouge', 'Corps asymétrique, vibrato flottant, sonorité surf et indie. Bon rapport qualité-prix.'],
        ['electriques', 'Demi-caisse Jazz 335', 215000, 0, 'guitare-electrique-sunburst', 'Demi-caisse à double pan coupé, rondeur jazzy et chaleur. Actuellement en rupture, réassort prévu.'],
        ['electriques', 'Prototype Luthier n°7 (1974)', 890000, 1, null, 'Pièce unique d\'un luthier indépendant, un seul exemplaire connu. Certificat d\'authenticité fourni.'],
        ['electriques', 'Guitare d\'initiation Rock Starter', 24900, 15, 'guitare-electrique-rouge', 'Pack débutant : guitare, housse et accordeur. Facile à jouer, parfaite pour les premiers accords.'],
        ['acoustiques', 'Dreadnought Folk D-28', 159000, 3, 'guitare-acoustique', 'Table épicéa massif, fond et éclisses en palissandre. Grave puissant et aigus cristallins.'],
        ['acoustiques', 'Auditorium Grand Concert', 119000, 5, 'guitare-acoustique', 'Format confortable avec pan coupé et électronique intégrée, prête pour la scène.'],
        ['acoustiques', 'Parlor Antique 1931', 520000, 1, 'guitare-acoustique', 'Petite guitare de salon des années 30, bois ancien, son boisé et intime. Pièce de collectionneur.'],
        ['acoustiques', 'Folk Voyage Compacte', 34900, 12, 'guitare-acoustique', 'Format réduit pour la route, livrée avec sac de transport rembourré.'],
        ['acoustiques', 'Douze cordes Americana', 89900, 2, 'guitare-acoustique', 'Douze cordes au son cristallin, table en cèdre rouge. Idéale pour l\'accompagnement.'],
        ['acoustiques', 'Jumbo Électro-acoustique Prestige', 149000, 0, null, 'Jumbo à préampli intégré et accordeur. Rupture de stock temporaire.'],
        ['classiques', 'Classique Concert Cèdre', 74900, 5, 'guitare-classique', 'Table en cèdre massif, manche acajou, cordes nylon. Sonorité ronde pour le répertoire classique.'],
        ['classiques', 'Flamenca Blanca Tradition', 98000, 2, 'guitare-classique', 'Cyprès blond et table épicéa, action basse, attaque sèche propre au flamenco.'],
        ['classiques', 'Classique Étude 3/4', 17900, 18, 'guitare-classique', 'Format 3/4 pour les jeunes élèves, finition mate, cordes nylon tension normale.'],
        ['classiques', 'Maître luthier Séville 1968', 640000, 1, 'guitare-classique', 'Guitare de concert d\'un atelier andalou, vernis à la gomme-laque. Instrument rare, très recherché.'],
        ['basses', 'Basse Précision 4 cordes', 109900, 3, 'basse', 'Basse quatre cordes au son rond et massif, manche érable, micro split-coil.'],
        ['basses', 'Basse Jazz 5 cordes', 134900, 2, 'basse', 'Cinq cordes polyvalente, deux micros simples, grande étendue dans le grave.'],
        ['basses', 'Basse Fretless Collection 1979', 295000, 1, 'basse', 'Basse sans frettes à la sonorité chantante, patine d\'époque, entretenue par un luthier.'],
        ['basses', 'Basse Starter Studio', 28900, 9, 'basse', 'Basse d\'initiation légère, parfaite pour débuter la basse électrique.'],
        ['accessoires', 'Médiators Medium (sachet de 12)', 590, 120, 'mediators', 'Douze médiators en celluloïd, épaisseur 0,73 mm, coloris assortis.'],
        ['accessoires', 'Médiators Jazz Lourds (sachet de 6)', 790, 80, 'mediators', 'Médiators de petite taille et épais (1,5 mm) pour une précision de jeu maximale.'],
        ['accessoires', 'Jeu de cordes électrique 010-046', 990, 60, null, 'Jeu de six cordes nickelées, tirant normal, son équilibré.'],
        ['accessoires', 'Jeu de cordes acoustique 012-053', 1290, 45, null, 'Cordes bronze phosphoreux, brillant et durable.'],
        ['accessoires', 'Câble jack instrument 6 m', 1990, 35, 'accessoire-cable', 'Câble blindé jack droit/coudé, gaine textile résistante.'],
        ['accessoires', 'Accordeur à pince chromatique', 1490, 50, null, 'Accordeur à pince compact, écran couleur lisible sur scène.'],
        ['accessoires', 'Sangle cuir vieilli', 3490, 14, null, 'Sangle en cuir véritable, largeur 7 cm, réglable, avec ancrages de sécurité.'],
        ['accessoires', 'Capodastre à came', 2290, 1, null, 'Capodastre acier à fermeture rapide, adapté aux manches électriques et acoustiques.'],
        ['accessoires', 'Housse rembourrée 20 mm', 5900, 22, null, 'Housse pour guitare électrique, deux poches et bretelles dorsales.'],
        ['accessoires', 'Pédale d\'overdrive Chaleur', 12900, 8, null, 'Pédale d\'overdrive à trois réglages, grain chaud pour le blues et le rock.'],
        ['accessoires', 'Pédale de délai Écho Analogique', 18900, 0, null, 'Délai analogique aux répétitions chaudes, jusqu\'à 600 ms. Rupture de stock.'],
        ['accessoires', 'Support de guitare en bois', 4500, 7, null, 'Support en hêtre massif, patins en feutre pour préserver le vernis.'],
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%app.demo_uploads_dir%')]
        private readonly string $dossierUploads,
        private readonly Filesystem $filesystem,
    ) {
    }

    public function build(): void
    {
        $this->nettoyerImagesDemo();

        $categories = [];
        foreach (self::CATEGORIES as $slug => $nom) {
            /** @var Category $categorie */
            $categorie = CategoryFactory::createOne(['name' => $nom, 'slug' => $slug]);
            $categories[$slug] = $categorie;
        }

        foreach (self::PRODUITS as [$slugCategorie, $nom, $prixEnCentimes, $stock, $image, $description]) {
            ProductFactory::createOne([
                'name' => $nom,
                'description' => $description,
                'priceInCents' => $prixEnCentimes,
                'stock' => $stock,
                'category' => $categories[$slugCategorie],
                'imageFilename' => null === $image ? null : $this->installerImage($image),
            ]);
        }

        UserFactory::new()->admin()->create([
            'email' => 'admin@demo.test',
            'firstName' => 'Alice',
            'lastName' => 'Administratrice',
        ]);
        UserFactory::createOne([
            'email' => 'client@demo.test',
            'firstName' => 'Camille',
            'lastName' => 'Cliente',
        ]);
        UserFactory::createMany(5);
    }

    /**
     * Copie une image de démo versionnée vers le dossier d'uploads sous un nom unique préfixé.
     * Retourne le nom de fichier à stocker dans `imageFilename`.
     */
    private function installerImage(string $source): string
    {
        $fichierSource = sprintf('%s/fixtures/images/%s.jpg', $this->projectDir, $source);
        $nom = sprintf('%s%s.jpg', self::PREFIXE_IMAGE, bin2hex(random_bytes(8)));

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
