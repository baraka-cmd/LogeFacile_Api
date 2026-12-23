<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Services\Media\MediaStorageService;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = is_array($this->data) ? $this->data : [];

        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'data' => $data,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'is_read' => (bool) $this->is_read,
            'read_at' => $this->read_at?->toISOString(),
            'is_archived' => ! (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'is_server_notification' => true,
            'image_url' => $this->image
                ? app(MediaStorageService::class)->url($this->image)
                : null,
        ];
    }
}
