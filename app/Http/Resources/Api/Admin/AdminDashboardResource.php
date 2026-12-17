<?php

namespace App\Http\Resources\Api\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminDashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'statistics' => [
                'total_utilisateurs' => (int) $this->resource['total_utilisateurs'],
                'total_proprietaires' => (int) $this->resource['total_proprietaires'],
                'total_locataires' => (int) $this->resource['total_locataires'],
                'total_annonces' => (int) $this->resource['total_annonces'],
                'annonces_publiees' => (int) $this->resource['annonces_publiees'],
                'logements_disponibles' => (int) $this->resource['logements_disponibles'],
                'logements_loues' => (int) $this->resource['logements_loues'],
                'annonces_retirees' => (int) $this->resource['annonces_retirees'],
            ],
        ];
    }
}
