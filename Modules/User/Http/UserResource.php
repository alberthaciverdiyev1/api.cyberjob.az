<?php

namespace Modules\User\Http;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class UserResource extends JsonResource
{
    public function toArray($request):array
    {
        return [
            'id' => $this->id,
            'name' => Str::title($this->name),
            'surname' => Str::title($this->surname),
            'email' => $this->email,
            'phone' => $this->phone,
            'total_balance' => $this->total_balance,
            'created_at' => $this->created_at,
        ];
    }
}
