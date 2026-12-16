<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Comptes en consultation ; seule la case « bloqué » est modifiable (ni création, ni suppression, ni rôles,
 * ni mot de passe). Un administrateur ne peut pas bloquer son propre compte.
 *
 * @extends AbstractCrudController<User>
 */
#[IsGranted('ROLE_ADMIN')]
final class UserCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Compte')
            ->setEntityLabelInPlural('Comptes')
            ->setSearchFields(['email', 'firstName', 'lastName'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(BooleanFilter::new('isBlocked', 'Bloqué'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnDetail();
        yield EmailField::new('email', 'Email')->hideOnForm();
        yield TextField::new('firstName', 'Prénom')->hideOnForm();
        yield TextField::new('lastName', 'Nom')->hideOnForm();
        yield ArrayField::new('roles', 'Rôles')->hideOnForm();
        yield DateTimeField::new('createdAt', 'Inscrit le')->hideOnForm();
        // Pas d'interrupteur en liste : sa requête AJAX contournerait la garde du formulaire d'édition.
        yield BooleanField::new('isBlocked', 'Bloqué')
            ->renderAsSwitch(false)
            ->setHelp('Un compte bloqué ne peut plus se connecter.');
    }

    /**
     * Défense en profondeur : refuse d'enregistrer le blocage du compte connecté, quel que soit le chemin
     * (formulaire, requête AJAX `ajaxEdit`). La valeur en mémoire est annulée avant de lever l'exception.
     */
    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $courant = $this->security->getUser();
        if ($entityInstance->isBlocked() && $courant instanceof User
            && $entityInstance->getId()->equals($courant->getId())) {
            $entityManager->refresh($entityInstance);

            throw new \DomainException('Vous ne pouvez pas bloquer votre propre compte.');
        }

        parent::updateEntity($entityManager, $entityInstance);
    }

    /**
     * Refuse (erreur de formulaire) qu'un administrateur bloque son propre compte.
     *
     * La valeur soumise est neutralisée avant l'hydratation (PRE_SUBMIT) : l'entité du compte connecté est
     * la même instance que celle du jeton de sécurité ; la modifier en mémoire, même sans l'enregistrer,
     * ferait déconnecter l'administrateur à la requête suivante.
     */
    /**
     * @param AdminContext<User> $context
     *
     * @return FormBuilderInterface<mixed>
     */
    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        $tentativeAutoBlocage = false;

        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $evenement) use (&$tentativeAutoBlocage): void {
            $compte = $evenement->getForm()->getData();
            $courant = $this->security->getUser();
            $donnees = $evenement->getData();
            if (!$compte instanceof User || !$courant instanceof User || !$compte->getId()->equals($courant->getId())) {
                return;
            }
            if (\is_array($donnees) && !empty($donnees['isBlocked'])) {
                $tentativeAutoBlocage = true;
                unset($donnees['isBlocked']);
                $evenement->setData($donnees);
            }
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $evenement) use (&$tentativeAutoBlocage): void {
            if ($tentativeAutoBlocage) {
                $evenement->getForm()->get('isBlocked')->addError(new FormError('Vous ne pouvez pas bloquer votre propre compte.'));
            }
        });

        return $builder;
    }
}
