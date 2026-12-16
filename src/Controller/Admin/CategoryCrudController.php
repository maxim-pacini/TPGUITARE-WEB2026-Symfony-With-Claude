<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\BatchActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Exception\EntityRemoveException;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<Category>
 */
#[IsGranted('ROLE_ADMIN')]
final class CategoryCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Catégorie')
            ->setEntityLabelInPlural('Catégories')
            ->setDefaultSort(['name' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnDetail();
        yield TextField::new('name', 'Nom')->setFormTypeOption('empty_data', '');
        yield TextField::new('slug', 'Slug')
            ->setFormTypeOption('empty_data', '')
            ->setHelp('Utilisé dans l\'URL du catalogue : minuscules, chiffres et tirets (ex. : electriques).');
    }

    /**
     * Une catégorie qui contient des produits ne peut pas être supprimée (la catégorie est obligatoire sur
     * `Product`, clé étrangère `RESTRICT`) : message flash et retour à la liste, sans erreur 500.
     *
     * @param AdminContext<Category> $context
     */
    public function delete(AdminContext $context): KeyValueStore|Response
    {
        $category = $context->getEntity()->getInstance();
        if ($category instanceof Category && $this->productRepository->count(['category' => $category]) > 0) {
            return $this->refuserSuppression($category);
        }

        try {
            return parent::delete($context);
        } catch (EntityRemoveException) {
            // Produit ajouté entre-temps : la contrainte de clé étrangère a refusé la suppression.
            return $this->refuserSuppression($category);
        }
    }

    /**
     * Suppression en masse : tout ou rien. Si une des catégories sélectionnées contient des produits, aucune
     * n'est supprimée (même message flash que la suppression unitaire) et on revient à la liste.
     *
     * @param AdminContext<Category>   $context
     * @param BatchActionDto<Category> $batchActionDto
     */
    public function batchDelete(AdminContext $context, BatchActionDto $batchActionDto): Response
    {
        foreach ($batchActionDto->getEntityIds() as $id) {
            if ($this->productRepository->count(['category' => $id]) > 0) {
                $categorie = $this->categoryRepository->find($id);

                return $this->refuserSuppression($categorie, 'Aucune catégorie n\'a été supprimée. ');
            }
        }

        try {
            return parent::batchDelete($context, $batchActionDto);
        } catch (EntityRemoveException) {
            return $this->refuserSuppression(null, 'Aucune catégorie n\'a été supprimée. ');
        }
    }

    private function refuserSuppression(mixed $category, string $prefixe = ''): Response
    {
        $this->addFlash('danger', $prefixe.\sprintf(
            'La catégorie « %s » contient des produits : déplacez-les vers une autre catégorie avant de la supprimer.',
            $category instanceof Category ? $category->getName() : '',
        ));

        return $this->redirect($this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction(Action::INDEX)
            ->generateUrl());
    }
}
