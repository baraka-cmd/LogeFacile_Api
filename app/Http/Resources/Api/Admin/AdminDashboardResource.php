<?php

namespace App\\Http\\Resources\\Api\\Admin;

use Illuminate\\Http\\Request;
use Illuminate\\Http\\Resources\\Json\\JsonResource;

class AdminDashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'period' => $this->resource['period'],
            'permissions' => $this->resource['permissions'],
            'statistics' => $this->resource['statistics'],
            'period_statistics' => $this->resource['period_statistics'],
            'visits' => $this->resource['visits'],
            'reviews' => $this->resource['reviews'],
            'support' => $this->resource['support'],
            'charts' => $this->resource['charts'],
            'distributions' => $this->resource['distributions'],
            'recent_activity' => $this->resource['recent_activity'],
            'unavailable_metrics' => $this->resource['unavailable_metrics'],
        ];
    }
}
