<?php

namespace Modules\Product\Services;

use App\Enums\Gender;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Modules\Category\Http\Entities\Category;
use Modules\Product\Http\Entities\Product;
use Modules\Product\Http\Entities\ProductImage;
use Modules\Product\Http\Resources\ProductResource;
use Illuminate\Support\Str;
use App\Helpers\TranslateHelper as Translate;
use Modules\User\Http\Entities\Basket;

class ProductService
{
    private Product $model;

    /**
     * @param Product $model
     */
    function __construct(Product $model)
    {
        $this->model = $model;
    }

    /**
     * @param $request
     * @return JsonResponse
     */
    public function list($request): JsonResponse
    {
        $params = $request->all();
        $locale = app()->getLocale();

        $discountCount = Product::whereNotNull('discount')
            ->where('is_active', 1)
            ->count();

        $query = Product::query()
            ->with(['colors', 'sizes', 'images', 'category', 'brand'])
            ->withAvg('reviews', 'rate')
            ->withCount('reviews');

        if (isset($params['is_active'])) {
            $query->where('is_active', $params['is_active']);
        } else {
            $query->where('is_active', 1);
        }

        if (isset($params['is_suggest'])) {
            $query->where('is_suggest', $params['is_suggest']);
        }

        if (!empty($params['discount'])) {
            $query->whereNotNull('discount');
        }

        if (!empty($params['gender']) && in_array($params['gender'], ['male', 'female', 'kids'])) {
            $query->where('gender', Gender::fromString($params['gender'])->value);
        }

        rangeFilter($query, 'price', $params);

//        if (!empty($params['category_ids']) && is_array($params['category_ids'])) {
//            $query->whereIn('category_id', $params['category_ids']);
//        }

        if (!empty($params['category_ids']) && is_array($params['category_ids'])) {

            $categoryIds = collect($params['category_ids']);
            $allCategoryIds = collect();

            $fetchChildren = function ($ids) use (&$fetchChildren, &$allCategoryIds) {
                $children = Category::whereIn('parent_id', $ids)->pluck('id');
                if ($children->isNotEmpty()) {
                    $allCategoryIds = $allCategoryIds->merge($children);
                    $fetchChildren($children);
                }
            };

            $allCategoryIds = $allCategoryIds->merge($categoryIds);

            $fetchChildren($categoryIds);

            $finalIds = $allCategoryIds->unique()->values();

            $query->whereIn('category_id', $finalIds);
        }


        if (!empty($params['brand_ids']) && is_array($params['brand_ids'])) {
            $query->whereIn('brand_id', $params['brand_ids']);
        }

        if (!empty($params['color_ids']) && is_array($params['color_ids'])) {
            $query->whereHas('colors', fn($q) => $q->whereIn('colors.id', $params['color_ids']));
        }

        if (!empty($params['size_ids']) && is_array($params['size_ids'])) {
            $query->whereHas('sizes', fn($q) => $q->whereIn('sizes.id', $params['size_ids']));
        }

        if (!empty($params['search'])) {
            filterLike($query, ['title', 'description'], $params);
        }

        orderBy($query, $params);

        $data = $query->paginate(20);

        $data->getCollection()->transform(function ($product) {
            $product->rate = ($product->reviews_avg_rate !== null) ? round($product->reviews_avg_rate, 2) : 0;
            $product->rate_count = $product->reviews_count;

            $product->is_favorite = Auth::check() ? $product->favoritedBy()->where('user_id', Auth::id())->exists() : false;

            return $product;
        });

        return response()->json(isset($params['is_application']) ? ProductResource::collection($data) : [
            'success' => 200,
            'message' => __('Products retrieved successfully.'),
            'data' => ProductResource::collection($data),
            'meta' => [
                'current_page' => $data->currentPage(),
                'last_page' => $data->lastPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'discount_count' => $discountCount,

            ],
        ]);
    }

    /**
     * Product details
     */
    public function details(int $id): JsonResponse
    {
        try {
            $product = $this->model->with([
                'colors', 'sizes', 'images', 'category', 'brand', 'reviews.user'
            ])->findOrFail($id);

            $product?->increment('views');

            $averageRate = $product->reviews()->avg('rate') ?? 5;

            $isFavorite = false;
            if (Auth::check()) {
                $isFavorite = $product->favoritedBy()
                    ->where('user_id', Auth::id())
                    ->exists();
            }

            $data = ProductResource::make($product);
            $data->rate = round($averageRate, 2);
            $data->rate_count = count($product->reviews);

            $data->is_favorite = $isFavorite;

            return responseHelper('Product details retrieved successfully.', 200, $data);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return responseHelper('Product not found.', 403, []);
        }
    }

    public function detailsAdmin(int $id): JsonResponse
    {
        try {
            $product = $this->model->with([
                'colors', 'sizes', 'images', 'category', 'brand', 'reviews.user'
            ])->findOrFail($id);

            $averageRate = $product->reviews()->avg('rate') ?? 5;

            $data = ProductResource::make($product);
            $data->rate = round($averageRate, 2);


            return response()->json([
                'success' => 200,
                'message' => __('Product details retrieved successfully.'),
                'data' => $product,
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => 404,
                'message' => __('Product not found.'),
                'data' => [],
            ]);
        }
    }

    /**
     * Add product
     */
    public function add($request): JsonResponse
    {
        $data = $request->validated();
        if (!isset($data['sku'])){
            $lastProduct = $this->model->orderByDesc('id')->first();
            if ($lastProduct && preg_match('/P(\d+)/', $lastProduct->sku, $matches)) {
                $nextNumber = (int)$matches[1] + 1;
            } else {
                $nextNumber = 1;
            }

            $data['sku'] = 'P' . str_pad($nextNumber, 6, '0', STR_PAD_LEFT);

            while ($this->model->where('sku', $data['sku'])->exists()) {
                $nextNumber++;
                $data['sku'] = 'P' . str_pad($nextNumber, 6, '0', STR_PAD_LEFT);
            }
        }
        if (isset($data['gender'])){
            $data['gender'] = Gender::fromString($data['gender'])->value;
        }

        $product = handleTransaction(function () use ($data, $request) {
            $images_arr = $request->hasFile('images') ? $request->file('images') : [];

            $languages = ['az', 'ru', 'en', 'tr'];

            $title = $data['title'] ?? ['az' => ''];
            foreach ($languages as $lang) {
                if (empty($title[$lang])) {
                    $title[$lang] = Translate::translate($title['az'], $lang);
                }
                $title[$lang] = Str::lower($title[$lang]);
            }

            $description = $data['description'] ?? ['az' => ''];
            foreach ($languages as $lang) {
                if (empty($description[$lang])) {
                    $description[$lang] = Translate::translate($description['az'], $lang);
                }
                $description[$lang] = Str::lower($description[$lang]);
            }

            $translations = [
                'title' => $title,
                'description' => $description,
            ];
            $colors = isset($data['colors']) && is_array($data['colors']) ? $data['colors'] : [];
            $sizes = isset($data['sizes']) && is_array($data['sizes']) ? $data['sizes'] : [];

            unset($data['title'], $data['description'], $data['images'], $data['colors'], $data['sizes']);

            $product = $this->model->create($data);

            $product->update($translations);

            if (!empty($colors)) {
                $product->colors()->sync($colors);
            }

            if (!empty($sizes)) {
                $product->sizes()->sync($sizes);
            }

            if (!empty($images_arr) && is_array($images_arr)) {
                $images = [];
                foreach ($images_arr as $image) {
                    $url = compressAndUploadImage($image, 'products','product');
                    $relativePath = str_replace(url('/'), '', $url);

                    $images[] = ['image_path' => ltrim($relativePath, '/')];
                }
                $product->images()->createMany($images);
            }


            return $product->refresh();
        }, 'Product added successfully.', ProductResource::class);

        return $product;
    }

    /**
     * Update product
     */

//    public function update($request, int $id): JsonResponse
//    {
//        $data = $request->validated();
//        $data = array_filter($data, fn($v) => $v !== null && $v !== '');
//
//        if (isset($data['title'])) {
//            $data['title'] = array_map(fn($v) => Str::lower($v), $data['title']);
//        }
//        if (isset($data['description'])) {
//            $data['description'] = array_map(fn($v) => Str::lower($v), $data['description']);
//        }
//        if (isset($data['gender'])) {
//            $data['gender'] = Gender::fromString($data['gender'])->value;
//        }
//
//        $product = handleTransaction(function () use ($data, $request, $id) {
//            $product = $this->model->findOrFail($id);
//            $images_arr = $request->hasFile('images') ? $request->file('images') : [];
//
//            $translations = [
//                'title' => $data['title'] ?? $product->title,
//                'description' => $data['description'] ?? $product->description,
//            ];
//
//            unset($data['title'], $data['description'], $data['images'], $data['colors'], $data['sizes']);
//
//            $product->update($data);
//            $product->update($translations);
//
//            // 🔹 Colors
//            if ($request->has('colors')) {
//                $colors = $request->input('colors', []);
//                if (!empty($colors)) {
//                    $product->colors()->sync($colors);
//                } else {
//                    $product->colors()->detach();
//                }
//            } else {
//                $product->colors()->detach();
//            }
//
//            if ($request->has('sizes')) {
//                $sizes = $request->input('sizes', []);
//                if (!empty($sizes)) {
//                    $product->sizes()->sync($sizes);
//                } else {
//                    $product->sizes()->detach();
//                }
//            } else {
//                $product->sizes()->detach();
//            }
//
//            // 🔹 Images
//            if (!empty($images_arr)) {
//                $images = [];
//                foreach ($images_arr as $image) {
//                    $path = compressAndUploadImage($image, 'products', 'product');
//                    $relativePath = str_replace(url('/'), '', $path);
//                    $images[] = ['image_path' => ltrim($relativePath, '/')];
//                }
//                $product->images()->createMany($images);
//            }
//
//            return $product->refresh();
//        }, 'Product updated successfully.', ProductResource::class);
//
//        return $product;
//    }
    public function update($request, int $id): JsonResponse
    {
        $data = $request->validated();
        \Log::error($data);
        $data = array_filter($data, fn($v) => $v !== null && $v !== '');

        if (isset($data['title'])) {
            $data['title'] = array_map(fn($v) => Str::lower($v), $data['title']);
        }
        if (isset($data['description'])) {
            $data['description'] = array_map(fn($v) => Str::lower($v), $data['description']);
        }
        if (isset($data['gender'])) {
            $data['gender'] = Gender::fromString($data['gender'])->value;
        }

        $product = handleTransaction(function () use ($data, $request, $id) {
            $product = $this->model->findOrFail($id);
            $images_arr = $request->hasFile('images') ? $request->file('images') : [];
            $existingImageIds = $request->input('existing_images', []);

            $translations = [
                'title' => $data['title'] ?? $product->title,
                'description' => $data['description'] ?? $product->description,
            ];

            unset($data['title'], $data['description'], $data['images'], $data['colors'], $data['sizes'],$data['existing_images']);

            $product->update($data);
            $product->update($translations);

            // 🔹 Colors
            if ($request->has('colors')) {
                $colors = $request->input('colors', []);
                $product->colors()->sync($colors ?: []);
            }

            // 🔹 Sizes
            if ($request->has('sizes')) {
                $sizes = $request->input('sizes', []);
                $product->sizes()->sync($sizes ?: []);
            }

            // 🔹 Images
            if (!empty($existingImageIds)) {
                $product->images()->whereNotIn('id', $existingImageIds)->each(function ($img) {
                    if (!empty($img->image_path) && \Storage::exists($img->image_path)) {
                        \Storage::delete($img->image_path);
                    }
                    $img->delete();
                });
            } else {
                foreach ($product->images as $img) {
                    if (!empty($img->image_path) && \Storage::exists($img->image_path)) {
                        \Storage::delete($img->image_path);
                    }
                    $img->delete();
                }
            }

            // 2️⃣ Yeni gelen resimleri kaydet
            if (!empty($images_arr)) {
                $images = [];
                foreach ($images_arr as $image) {
                    $path = compressAndUploadImage($image, 'products', 'product');
                    $relativePath = str_replace(url('/'), '', $path);
                    $images[] = ['image_path' => ltrim($relativePath, '/')];
                }
                $product->images()->createMany($images);
            }

            return $product->refresh();
        }, 'Product updated successfully.', ProductResource::class);

        return $product;
    }

    /**
     * Delete product
     */
    public function delete(int $id): JsonResponse
    {
        $response = handleTransaction(
            function () use ($id) {
                $product = $this->model->findOrFail($id);

                Basket::where('product_id', $product->id)->delete();

                $product->delete();

                return $product;
            },
            'Product deleted successfully.'
        );

        return $response;
    }

    public function statistics(): JsonResponse
    {
        $withRelations = ['images', 'brand'];

        $statistics = [
            'total_products' => $this->model->count(),
            'discounted_products' => $this->model->whereNotNull('discount')->count(),

            'most_viewed_products' => ProductResource::collection(
                $this->model
                    ->with($withRelations)
                    ->orderByDesc('views')
                    ->limit(5)
                    ->get()
            ),
//
//            'most_reviewed_products' => ProductResource::collection(
//                $this->model
//                    ->with($withRelations)
//                    ->withCount('reviews')
//                    ->orderByDesc('reviews_count')
//                    ->limit(5)
//                    ->get()
//            ),
        ];

        return response()->json([
            'success' => true,
            'status_code' => 200,
            'message' => __('Statistics retrieved successfully.'),
            'data' => $statistics,
        ]);
    }


}
