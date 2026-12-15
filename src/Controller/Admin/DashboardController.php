<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Tableau de bord de l'administration (`/admin`), réservé à `ROLE_ADMIN`.
 *
 * Défense en profondeur : en plus de l'`access_control` de `security.yaml`, l'attribut `#[IsGranted]`
 * protège le contrôleur lui-même.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractDashboardController
{
    /** Un produit dont le stock est inférieur ou égal à ce seuil est signalé (épuisé ou stock faible). */
    public const int LOW_STOCK_THRESHOLD = 2;

    private const int LOW_STOCK_LIST_LIMIT = 10;

    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly ProductRepository $productRepository,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'to_ship_count' => $this->orderRepository->countByStatus(OrderStatus::Paid),
            'to_ship_url' => $this->filteredOrdersUrl(OrderStatus::Paid),
            'pending_count' => $this->orderRepository->countByStatus(OrderStatus::PendingPayment),
            'pending_url' => $this->filteredOrdersUrl(OrderStatus::PendingPayment),
            'low_stock_threshold' => self::LOW_STOCK_THRESHOLD,
            'low_stock_count' => $this->productRepository->countLowStock(self::LOW_STOCK_THRESHOLD),
            'low_stock_products' => $this->productRepository->findLowStock(self::LOW_STOCK_THRESHOLD, self::LOW_STOCK_LIST_LIMIT),
            'low_stock_url' => $this->adminUrlGenerator
                ->unsetAll()
                ->setController(ProductCrudController::class)
                ->setAction('index')
                ->set('filters', ['stock' => ['comparison' => '<=', 'value' => self::LOW_STOCK_THRESHOLD]])
                ->generateUrl(),
            // Montants en centimes (int), formatés par le filtre Twig `price`.
            'revenue_in_cents' => $this->orderRepository->sumTotalInCentsByStatuses([OrderStatus::Paid, OrderStatus::Shipped]),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('Lutherie du Marais — Administration');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'internal:home');
        yield MenuItem::linkTo(ProductCrudController::class, 'Produits');
        yield MenuItem::linkTo(CategoryCrudController::class, 'Catégories');
        yield MenuItem::linkTo(OrderCrudController::class, 'Commandes');
        yield MenuItem::linkTo(UserCrudController::class, 'Comptes');
        yield MenuItem::linkToRoute('Retour à la boutique', null, 'app_catalog_index');
    }

    private function filteredOrdersUrl(OrderStatus $status): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(OrderCrudController::class)
            ->setAction('index')
            ->set('filters', ['status' => ['comparison' => '=', 'value' => $status->value]])
            ->generateUrl();
    }
}
