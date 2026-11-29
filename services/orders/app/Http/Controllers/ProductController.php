<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductIndexRequest;
use App\Http\Resources\ProductResource;
use App\Queries\ProductIndexQuery;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    /**
     * Consultar el catálogo.
     *
     * Lista los productos activos ordenados por SKU. Admite búsqueda, rango de
     * precios y paginación.
     */
    #[Response(200, 'Listado paginado de productos activos.')]
    public function index(ProductIndexRequest $request, ProductIndexQuery $query): JsonResponse
    {
        $filters = $request->validated();
        $products = $query->execute($filters);

        return ProductResource::collection($products->appends($filters))
            ->response();
    }
}
