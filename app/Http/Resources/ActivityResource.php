<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Activity
 */
class ActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor' => [
                'id' => $this->actor->id,
                'name' => $this->actor->name,
                'role' => $this->actor->role->value,
            ],
            'from_status' => $this->from_status->value,
            'to_status' => $this->to_status->value,
            'comment' => $this->comment,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
