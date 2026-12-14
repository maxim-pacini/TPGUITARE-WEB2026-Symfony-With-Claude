<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CatalogQuery;
use App\Entity\Category;
use App\Entity\Product;
use App\Service\Catalog\ProductCatalog;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class CatalogController extends AbstractController
{
    public function __construct(private readonly ProductCatalog $catalog)
    {
    }

    #[Route('/', name: 'app_catalog_index', methods: ['GET'])]
    public function index(#[MapQueryString(validationFailedStatusCode: 404)] CatalogQuery $query = new CatalogQuery()): Response
    {
        return $this->render('catalog/index.html.twig', [
            'category' => null,
            'page' => $this->catalog->getPage($query->page) ?? throw new NotFoundHttpException('Page inexistante.'),
        ]);
    }

    #[Route('/categorie/{slug}', name: 'app_catalog_category', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'])]
    public function category(
        #[MapEntity(mapping: ['slug' => 'slug'])] Category $category,
        #[MapQueryString(validationFailedStatusCode: 404)] CatalogQuery $query = new CatalogQuery(),
    ): Response {
        return $this->render('catalog/index.html.twig', [
            'category' => $category,
            'page' => $this->catalog->getPage($query->page, $category) ?? throw new NotFoundHttpException('Page inexistante.'),
        ]);
    }

    #[Route('/produit/{id}', name: 'app_catalog_product', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function product(Product $product): Response
    {
        return $this->render('catalog/product.html.twig', ['product' => $product]);
    }
}
