<?php

namespace App\Queries;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ProductIndexQuery
{
    /**
     * @return LengthAwarePaginator<int, Product>
     */
    public function execute(array $filters): LengthAwarePaginator
    {
        $query = Product::query()->where('is_active', true);

        if (isset($filters['search'])) {
            $pattern = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            $query->where(fn (Builder $query) => $query
                ->whereRaw("LOWER(sku) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '!'", [$pattern])
            );
        }

        if (isset($filters['min_price'])) {
            $query->where('price', '>=', $filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $query->where('price', '<=', $filters['max_price']);
        }

        return $query->orderBy('sku')->paginate(
            perPage: (int) ($filters['per_page'] ?? 15),
            page: (int) ($filters['page'] ?? 1),
        );
    }
}
