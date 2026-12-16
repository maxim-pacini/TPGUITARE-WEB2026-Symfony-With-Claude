<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use App\Entity\Product;
use App\Enum\ProductCondition;
use App\Exception\StockAdjustmentException;
use App\Repository\CategoryRepository;
use App\Service\Catalog\StockAdjuster;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NumericFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * CRUD des produits. Le prix est saisi en euros mais stocké en centimes (`int`) ; l'image passe par Vich
 * (contraintes MIME et taille sur l'entité, nom généré par `UniqidNamer`).
 *
 * Le stock n'est pas modifiable dans le formulaire d'édition (il écraserait sans verrou un paiement concurrent) :
 * il se règle par l'action « Ajuster le stock » (delta signé, POST + CSRF, {@see StockAdjuster}, verrou pessimiste).
 *
 * La suppression est autorisée : les lignes de commande (snapshot) sont conservées, leur lien passe à NULL
 * (`ON DELETE SET NULL`) et les fichiers d'image restent sur le disque (`delete_on_remove: false`).
 *
 * @extends AbstractCrudController<Product>
 */
#[IsGranted('ROLE_ADMIN')]
final class ProductCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function __construct(
        private readonly CategoryRepository $categoryRepository,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly StockAdjuster $stockAdjuster,
    ) {
    }

    /**
     * Sans catégorie, aucun produit ne peut être créé (catégorie obligatoire) : message et retour à la liste
     * des catégories plutôt qu'un formulaire inutilisable.
     *
     * @param AdminContext<Product> $context
     */
    public function new(AdminContext $context): KeyValueStore|Response
    {
        if (0 === $this->categoryRepository->count([])) {
            $this->addFlash('warning', 'Créez d\'abord une catégorie : un produit doit en avoir une.');

            return $this->redirect($this->adminUrlGenerator
                ->unsetAll()
                ->setController(CategoryCrudController::class)
                ->setAction(Action::INDEX)
                ->generateUrl());
        }

        return parent::new($context);
    }

    public function createEntity(string $entityFqcn): Product
    {
        // Le constructeur exige des valeurs ; le formulaire les remplace à la soumission. Le champ « catégorie »
        // n'accepte qu'une entité gérée par Doctrine : la première catégorie (par nom) est présélectionnée.
        $categorie = $this->categoryRepository->findOneBy([], ['name' => 'ASC']) ?? new Category();

        return new Product('', 0, $categorie);
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Produit')
            ->setEntityLabelInPlural('Produits')
            ->setSearchFields(['name', 'brand', 'description'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $ajuster = Action::new('adjustStock', 'Ajuster le stock')
            ->linkToCrudAction('adjustStock')
            ->setTemplatePath('admin/action/adjust_stock.html.twig')
            ->renderAsButton('button');

        return $actions->add(Crud::PAGE_DETAIL, $ajuster);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('category', 'Catégorie'))
            ->add(ChoiceFilter::new('condition', 'État')->setChoices($this->choixEtats()))
            ->add(NumericFilter::new('stock', 'Stock'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnDetail();
        yield TextField::new('imageFilename', 'Image')
            ->setTemplatePath('admin/field/product_thumbnail.html.twig')
            ->hideOnForm();
        yield TextField::new('name', 'Nom')->setFormTypeOption('empty_data', '');
        yield AssociationField::new('category', 'Catégorie');
        yield MoneyField::new('priceInCents', 'Prix')
            ->setCurrency('EUR')
            ->setStoredAsCents(true)
            ->setNumDecimals(2)
            // Champ vidé : 0 (refusé par la contrainte « positif »), jamais null (TypeError sur le setter `int`).
            ->setFormTypeOption('empty_data', '0');
        // Absent du formulaire d'édition : voir l'action « Ajuster le stock » (écriture sous verrou).
        yield IntegerField::new('stock', 'Stock')->setFormTypeOption('empty_data', '0')->hideWhenUpdating();
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield TextField::new('brand', 'Marque')->setRequired(false);
        yield ChoiceField::new('condition', 'État')
            ->setChoices($this->choixEtatsEnum())
            ->renderAsNativeWidget();
        yield IntegerField::new('manufactureYear', 'Année de fabrication')
            ->setRequired(false)
            ->setHelp('Obligatoire pour un instrument vintage ; comprise entre 1800 et l\'année en cours.')
            ->hideOnIndex();
        yield BooleanField::new('leftHanded', 'Gaucher')->hideOnIndex();
        yield IntegerField::new('stringCount', 'Nombre de cordes')
            ->setRequired(false)
            ->setHelp('De 4 à 12.')
            ->hideOnIndex();
        yield TextField::new('imageFile', 'Image')
            ->setFormType(VichImageType::class)
            ->setFormTypeOptions([
                'allow_delete' => true,
                'delete_label' => 'Retirer l\'image',
                'download_uri' => false,
                'image_uri' => false,
                'required' => false,
            ])
            ->setHelp('JPEG, PNG ou WebP, 5 Mo maximum. Le nom du fichier est généré automatiquement.')
            ->onlyOnForms();
        yield DateTimeField::new('createdAt', 'Créé le')->onlyOnDetail();
        yield DateTimeField::new('updatedAt', 'Modifié le')->onlyOnDetail();
    }

    /**
     * @return array<string, ProductCondition>
     */
    private function choixEtatsEnum(): array
    {
        $choix = [];
        foreach (ProductCondition::cases() as $etat) {
            $choix[$etat->label()] = $etat;
        }

        return $choix;
    }

    /**
     * Valeurs scalaires, pour le filtre (comparaison SQL sur la colonne).
     *
     * @return array<string, string>
     */
    private function choixEtats(): array
    {
        $choix = [];
        foreach (ProductCondition::cases() as $etat) {
            $choix[$etat->label()] = $etat->value;
        }

        return $choix;
    }

    /**
     * @param AdminContext<Product> $context
     */
    #[AdminRoute(path: '/{entityId}/adjust-stock', name: 'adjust_stock', options: ['methods' => ['POST']])]
    public function adjustStock(AdminContext $context): Response
    {
        $produit = $context->getEntity()->getInstance();
        if (!$produit instanceof Product) {
            throw $this->createNotFoundException('Produit introuvable.');
        }

        $request = $context->getRequest();
        $jeton = $request->request->get('_token');
        $delta = filter_var($request->request->get('delta'), \FILTER_VALIDATE_INT);

        if (!\is_string($jeton) || !$this->isCsrfTokenValid(self::idJetonStock($produit), $jeton)) {
            $this->addFlash('danger', 'Jeton de sécurité invalide ou expiré : le stock n\'a pas été modifié, veuillez réessayer.');
        } elseif (false === $delta) {
            $this->addFlash('danger', 'Ajustement invalide : saisissez un entier relatif non nul (par exemple 5 ou -2).');
        } else {
            try {
                $ajustement = $this->stockAdjuster->adjust($produit, $delta);
                $this->addFlash('success', \sprintf('Stock de « %s » ajusté de %d à %d.', $produit->getName(), $ajustement->before, $ajustement->after));
            } catch (StockAdjustmentException $e) {
                $this->addFlash('danger', \sprintf('Stock de « %s » inchangé : %s', $produit->getName(), $e->getMessage()));
            }
        }

        return $this->redirect($this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId($produit->getId()->toRfc4122())
            ->generateUrl());
    }

    /** Identifiant du jeton CSRF, repris par le gabarit `admin/action/adjust_stock.html.twig`. */
    public static function idJetonStock(Product $produit): string
    {
        return 'admin_product_adjust_stock_'.$produit->getId()->toRfc4122();
    }
}
