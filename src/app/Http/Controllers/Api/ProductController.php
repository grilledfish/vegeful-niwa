<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Product::class);
        $input = $request->validate(['active' => ['sometimes', 'in:0,1,all'], 'code' => ['sometimes', 'string', 'max:30'], 'name' => ['sometimes', 'string', 'max:120'], 'sort' => ['sometimes', 'in:product_code,name,category_code,selling_price,tax_rate,active,created_at'], 'direction' => ['sometimes', 'in:asc,desc'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = Product::query()->with('standardRecipe.activeVersion');
        if (($input['active'] ?? '1') !== 'all') {
            $query->where('active', ($input['active'] ?? '1') === '1');
        }
        if (isset($input['code'])) {
            $query->whereRaw('LOWER(product_code) LIKE ?', ['%'.mb_strtolower($input['code']).'%']);
        }
        if (isset($input['name'])) {
            $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($input['name']).'%']);
        }

        return ProductResource::collection($query->orderBy($input['sort'] ?? 'product_code', $input['direction'] ?? 'asc')->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function store(StoreProductRequest $request): ProductResource
    {
        Gate::authorize('create', Product::class);

        return new ProductResource($this->service->create($request->validated()));
    }

    public function show(Product $product): ProductResource
    {
        Gate::authorize('view', $product);

        return new ProductResource($product->load('standardRecipe.activeVersion'));
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        Gate::authorize('update', $product);

        return new ProductResource($this->service->update($product, $request->validated()));
    }
}
