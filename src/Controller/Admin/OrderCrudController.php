<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\OrderNotShippableException;
use App\Exception\PaymentRefusedException;
use App\Payment\PaymentProcessor;
use App\Service\Order\OrderShipper;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Commandes en lecture seule (ni création, ni modification, ni suppression) ; seules les transitions
 * `ship` et `refund` sont proposées, en POST avec jeton CSRF, et seulement si le workflow les autorise.
 *
 * - `ship` : {@see OrderShipper} (verrou pessimiste) ;
 * - `refund` : {@see PaymentProcessor::refund()} ; le stock n'est remis en place automatiquement que depuis `paid`.
 *
 * @extends AbstractCrudController<Order>
 */
#[IsGranted('ROLE_ADMIN')]
final class OrderCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly WorkflowInterface $orderProcessStateMachine,
        private readonly OrderShipper $orderShipper,
        private readonly PaymentProcessor $paymentProcessor,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Commande')
            ->setEntityLabelInPlural('Commandes')
            ->setSearchFields(['reference', 'customer.email', 'customer.lastName'])
            // En ligne (et non en menu déroulant) : le menu ignore le gabarit POST + CSRF des actions.
            ->showEntityActionsInlined()
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $expedier = Action::new('ship', 'Marquer comme expédiée')
            ->linkToCrudAction('ship')
            ->setTemplatePath('admin/action/post_csrf.html.twig')
            ->renderAsButton('button')
            ->asSuccessAction()
            ->displayIf(fn (Order $commande): bool => $this->orderProcessStateMachine->can($commande, 'ship'));

        $rembourser = Action::new('refund', 'Rembourser')
            ->linkToCrudAction('refund')
            ->setTemplatePath('admin/action/post_csrf.html.twig')
            ->renderAsButton('button')
            ->asDangerAction()
            ->askConfirmation(static fn (Order $commande): string => OrderStatus::Paid === $commande->getStatus()
                ? 'Rembourser cette commande ? Le stock des produits sera remis en place automatiquement.'
                : 'Rembourser cette commande expédiée ? Le stock ne sera PAS remis en place automatiquement : ajustez-le à la main dans les produits.')
            ->displayIf(fn (Order $commande): bool => $this->orderProcessStateMachine->can($commande, 'refund'));

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $expedier)
            ->add(Crud::PAGE_INDEX, $rembourser)
            ->add(Crud::PAGE_DETAIL, $expedier)
            ->add(Crud::PAGE_DETAIL, $rembourser);
    }

    public function configureFilters(Filters $filters): Filters
    {
        $statuts = [];
        foreach (OrderStatus::cases() as $statut) {
            $statuts[$statut->label()] = $statut->value;
        }

        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices($statuts))
            ->add(DateTimeFilter::new('createdAt', 'Date'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnDetail();
        yield TextField::new('reference', 'Référence');
        yield DateTimeField::new('createdAt', 'Date');
        yield AssociationField::new('customer', 'Client');
        yield Field::new('status', 'Statut')
            ->setTemplatePath('admin/field/order_status.html.twig');
        yield MoneyField::new('totalInCents', 'Total')
            ->setCurrency('EUR')
            ->setStoredAsCents(true)
            ->setNumDecimals(2);
        yield Field::new('items', 'Lignes de la commande')
            ->setTemplatePath('admin/field/order_items.html.twig')
            ->onlyOnDetail();
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute(path: '/{entityId}/ship', name: 'ship', options: ['methods' => ['POST']])]
    public function ship(AdminContext $context): Response
    {
        $commande = $this->commandeDuContexte($context);
        if ($this->jetonInvalide($context, 'ship', $commande)) {
            return $this->retourDetail($commande);
        }

        try {
            $this->orderShipper->ship($commande);
            $this->addFlash('success', \sprintf('La commande %s est marquée comme expédiée.', $commande->getReference()));
        } catch (OrderNotShippableException $e) {
            $this->addFlash('danger', \sprintf('Commande %s : %s', $commande->getReference(), $e->getMessage()));
        }

        return $this->retourDetail($commande);
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute(path: '/{entityId}/refund', name: 'refund', options: ['methods' => ['POST']])]
    public function refund(AdminContext $context): Response
    {
        $commande = $this->commandeDuContexte($context);
        if ($this->jetonInvalide($context, 'refund', $commande)) {
            return $this->retourDetail($commande);
        }

        $etaitPayee = OrderStatus::Paid === $commande->getStatus();
        try {
            $this->paymentProcessor->refund($commande);
            $this->addFlash('success', $etaitPayee
                ? \sprintf('La commande %s est remboursée ; le stock des produits a été remis en place.', $commande->getReference())
                : \sprintf('La commande %s est remboursée. Elle était expédiée : le stock n\'a pas été remis en place, ajustez-le à la main si nécessaire.', $commande->getReference()));
        } catch (PaymentRefusedException $e) {
            $this->addFlash('danger', \sprintf('Commande %s : %s', $commande->getReference(), implode(' ', $e->getReasons())));
        }

        return $this->retourDetail($commande);
    }

    /**
     * @param AdminContext<Order> $context
     */
    private function commandeDuContexte(AdminContext $context): Order
    {
        $commande = $context->getEntity()->getInstance();
        if (!$commande instanceof Order) {
            throw $this->createNotFoundException('Commande introuvable.');
        }

        return $commande;
    }

    /**
     * Vérifie le jeton CSRF (propre à l'action et à la commande) ; ajoute un message flash s'il est invalide.
     *
     * @param AdminContext<Order> $context
     */
    private function jetonInvalide(AdminContext $context, string $action, Order $commande): bool
    {
        $jeton = $context->getRequest()->request->get('_token');
        if (\is_string($jeton) && $this->isCsrfTokenValid(self::idJeton($action, $commande), $jeton)) {
            return false;
        }

        $this->addFlash('danger', 'Jeton de sécurité invalide ou expiré : l\'action n\'a pas été effectuée, veuillez réessayer.');

        return true;
    }

    /** Identifiant du jeton CSRF, repris par le gabarit `admin/action/post_csrf.html.twig`. */
    public static function idJeton(string $action, Order $commande): string
    {
        return \sprintf('admin_order_%s_%s', $action, $commande->getId()->toRfc4122());
    }

    private function retourDetail(Order $commande): Response
    {
        return $this->redirect($this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId($commande->getId()->toRfc4122())
            ->generateUrl());
    }
}
