<?php

namespace Modules\Notification\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Notification\Http\Entities\Notification;
use Modules\Notification\Http\Resources\NotificationResource;

class NotificationService
{
    private Notification $model;

    public function __construct(Notification $model)
    {
        $this->model = $model;
    }

    public function add(array $data): Notification
    {
        return DB::transaction(function () use ($data) {
            $notification = $this->model->create([
                'title' => isset($data['title']) ? Str::lower($data['title']) : '',
                'body' => isset($data['body']) ? Str::lower($data['body']) : '',
                'user_id' => $data['user_id'] ?? null,
                'all' => $data['all'] ?? false,
                'data' => $data['data'] ?? null,
            ]);

            if (!empty($data['user_id'])) {
                $notification->users()->attach($data['user_id']);
            }

            return $notification;
        });
    }


    public function addMultiple(array $notificationData, array $userIds, bool $all = false): bool
    {
        try {
            DB::beginTransaction();

            $notification = $this->model->create([
                'title'   => isset($notificationData['title']) ? Str::lower($notificationData['title']) : '',
                'body'    => isset($notificationData['body']) ? Str::lower($notificationData['body']) : '',
                'user_id' => $all ? null : ($notificationData['user_id'] ?? null),
                'all'     => $all,
                'data'    => $notificationData['data'] ?? null,
            ]);

            if (!$all && !empty($userIds)) {
                $notification->users()->attach($userIds);
            }

            DB::commit();
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Notification addMultiple failed', ['error' => $e->getMessage()]);
            return false;
        }
    }


    /**
     * Notification list
     */
    public function listAdmin($request)
    {
        $filters = $request->all();

        $query = $this->model
            ->with(['users'])
            ->orderBy('created_at', 'desc');

        if (!empty($filters['user_id'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('user_id', $filters['user_id'])
                    ->orWhereHas('users', function ($q2) use ($filters) {
                        $q2->where('users.id', $filters['user_id']);
                    });
            });
        }

        if (!empty($filters['search'])) {
            $search = Str::lower($filters['search']);

            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%");
            });
        }

        if (!empty($filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->where('created_at', '<=', $filters['date_to']);
        }

        $notifications = $query->paginate(20);

        return responseHelper(
            'Notifications retrieved successfully.',
            200,
            NotificationResource::collection($notifications)
        );
    }


    public function list($request)
    {
        $filters = $request->all();

        $query = $this->model
            ->orderBy('created_at', 'desc');

            $userId = auth()->id();
            $query->where(function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->orWhere('all', true)
                    ->orWhereHas('users', fn($q2) => $q2->where('users.id', $userId));
            });

        $notifications = $query->paginate(20);

        return responseHelper(
            'Notifications retrieved successfully.',
            200,
            NotificationResource::collection($notifications)
        );
    }

    public function delete(int $notificationId)
    {
        try {
            DB::beginTransaction();

            $notification = $this->model->find($notificationId);

            if (!$notification) {
                return false;
            }

            $notification->users()->detach();

            $notification->delete();

            DB::commit();

            return responseHelper(
                'Notifications deleted successfully.',
                200,
            );
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Notification delete failed', [
                'notification_id' => $notificationId,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }


}
