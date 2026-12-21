<?php

namespace App\Http\Resources\Api\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminDashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource;
        return [
            'period' => $data['period'],
            'statistics' => array_map('intval', $data['statistics']),
            'attention' => (object) $data['attention'],
            'visits' => (object) $data['visits'],
            'reviews' => (object) $data['reviews'],
            'support' => (object) $data['support'],
            'permissions' => $data['permissions'],
            'charts' => (object) $data['charts'],
            'distributions' => (object) $data['distributions'],
            'unavailable_metrics' => (object) $data['unavailable_metrics'],
            'recent_activity' => $data['recent_activity'],
        ];
    }
}
