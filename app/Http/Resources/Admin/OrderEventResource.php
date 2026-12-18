<?php

namespace App\Http\Resources\Admin;

use App\Models\OrderEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrderEvent */
class OrderEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'note' => $this->note,
            'changes' => (object) $this->changes,
            // Null for system events, or if the admin account was deleted.
            'user' => $this->user === null ? null : ['id' => $this->user->id, 'name' => $this->user->name],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
