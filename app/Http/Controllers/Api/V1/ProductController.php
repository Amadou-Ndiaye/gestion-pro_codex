<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category' => ['sometimes', 'nullable', 'string', 'max:150'],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'inactive'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $products = Product::query()
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $like = "%{$search}%";
                $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('sku', 'like', $like));
            })
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function options(): JsonResponse
    {
        return response()->json([
            'data' => [
                'categories' => Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
                'total' => Product::query()->count(),
                'active_count' => Product::query()->where('is_active', true)->count(),
                'low_stock_count' => Product::query()->where('is_active', true)->whereColumn('quantity', '<=', 'alert_threshold')->count(),
                'low_stock_products' => ProductResource::collection(
                    Product::query()->where('is_active', true)->whereColumn('quantity', '<=', 'alert_threshold')
                        ->orderBy('quantity')->limit(5)->get(),
                )->resolve(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['sku' => Str::upper(trim((string) $request->input('sku', '')))]);
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:80', Rule::unique('products', 'sku')],
            ...$this->commonRules(),
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'alert_threshold' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'is_active' => ['required', 'boolean'],
        ]);

        $product = Product::query()->create($data);

        return ProductResource::make($product)->response()->setStatusCode(201);
    }

    public function show(Product $product): ProductResource
    {
        return ProductResource::make($product);
    }

    public function update(Request $request, Product $product): ProductResource
    {
        $request->merge(['sku' => Str::upper(trim((string) $request->input('sku', $product->sku)))]);
        $data = $request->validate([
            'sku' => ['sometimes', 'required', 'string', 'max:80', Rule::unique('products', 'sku')->ignore($product->id)],
            ...$this->commonRules(true),
            'purchase_price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999999.99'],
            'sale_price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999999.99'],
            'quantity' => ['sometimes', 'required', 'integer', 'min:0', 'max:4294967295'],
            'alert_threshold' => ['sometimes', 'required', 'integer', 'min:0', 'max:4294967295'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ]);

        $product->fill($data)->save();

        return ProductResource::make($product->refresh());
    }

    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json(status: 204);
    }

    /** @return array<string, array<int, mixed>> */
    private function commonRules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'category' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }
}
