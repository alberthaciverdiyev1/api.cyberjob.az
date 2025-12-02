<?php

namespace Modules\Delivery\Services;

use App\Enums\City;
use Illuminate\Http\JsonResponse;
use Modules\Delivery\Http\Resources\DeliveryResource;
use Modules\Delivery\Http\Entities\Delivery;

class DeliveryService
{
    private Delivery $model;

    function __construct(Delivery $model)
    {
        $this->model = $model;
    }

    /**
     * list
     */
//    public function list($request): JsonResponse
//    {
//        $params = $request->all();
//
//        $query = $this->model->query()->select(['id', 'city_name', 'price', 'is_active', 'free_from', 'delivery_time']);
//        $query = filterLike($query, ['city_name'], $params);
//
//        if (isset($params['is_active'])) {
//            $query->where('is_active', $params['is_active']);
//        } else {
//            $query->where('is_active', 1);
//        }
//
//        $data = $query->orderBy('price', 'desc')->paginate(20);
//
//        return responseHelper('Deliveries retrieved successfully.', 200, DeliveryResource::collection($data));
//    }

    public function list($request): JsonResponse
    {
        $params = $request->all();

        $query = $this->model->query()->select(['id', 'city_name', 'price', 'is_active', 'free_from', 'delivery_time']);

        if (!empty($params['search'])) {
            $cityEnum = City::search($params['search']);
            if ($cityEnum) {
                $query->where('city_name', $cityEnum->value);
            }
        }

      //  $query = filterLike($query, ['city_name'], $params);

        if (isset($params['is_active'])) {
            $query->where('is_active', $params['is_active']);
        } else {
            $query->where('is_active', 1);
        }

        $data = $query->orderBy('price', 'desc')->paginate(20);

        return responseHelper('Deliveries retrieved successfully.', 200, DeliveryResource::collection($data));
    }

    /**
     * details
     */
    public function details(int $id = null, string $name): JsonResponse
    {
        try {
            if (!$id && !$name) {
                return response()->json([
                    'success' => 400,
                    'message' => __('Either ID or city name must be provided.'),
                    'data' => [],
                ]);
            }

            $delivery = $id
                ? $this->model->findOrFail($id)
                : $this->model->where('city_name', $name)->firstOrFail();

            return response()->json([
                'success' => 200,
                'message' => __('Delivery details retrieved successfully.'),
                'data' => DeliveryResource::make($delivery),
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => 403,
                'message' => __('Delivery not found.'),
                'data' => [],
            ]);
        }
    }

    public function cities()
    {
        $cities = [];
        $list = City::list();

        foreach ($list as $key => $value) {
            $cities[] = [
                'key' => $key,
                'name' => $value,
            ];
        }
        return responseHelper('Cities retrieved successfully.', 200, $cities);
    }

    /**
     * Add
     */
    public function add($request): JsonResponse
    {
        $validated = $request->validated();
        $name = $this->model->where('city_name', $validated['city_name'])->first();

        if ($this->model->where('city_name', $validated['city_name'])->exists()) {
            return response()->json([
                'success' => 400,
                'message' => __('A delivery entry for this city already exists.'),
                'data' => [],
            ]);
        }
        $delivery = handleTransaction(
            fn() => $this->model->create($validated)->refresh(),
            'Delivery added successfully.',
            DeliveryResource::class
        );

        return $delivery;
    }

    /**
     * Update
     */
    public function update($request, int $id): JsonResponse
    {
        $validated = $request->validated();
        \Log::error($validated);

        $delivery = handleTransaction(
            function () use ($validated, $id) {
                $delivery = $this->model->findOrFail($id);
                $delivery->update($validated);
                return $delivery->refresh();
            },
            'Delivery updated successfully.',
            DeliveryResource::class
        );

        return $delivery;
    }

    /**
     * DELETE
     */
    public function delete(int $id): JsonResponse
    {
        $response = handleTransaction(
            function () use ($id) {
                $delivery = $this->model->findOrFail($id);
                $delivery->delete();
                return $delivery;
            },
            'Delivery deleted successfully.'
        );

        return $response;
    }
}
