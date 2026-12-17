<?php

namespace App\Http\Requests\Api\Listing;

use Illuminate\Foundation\Http\FormRequest;

class ListingFavoriteIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'sort' => ['sometimes', 'string', 'in:recent,rent_asc,rent_desc'],
            'availability_status' => ['sometimes', 'nullable', 'string', 'in:available,rented'],
            'page' => ['sometimes', 'integer', 'min:0'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'sort.in' => 'Le tri demandé n’est pas pris en charge.',
            'availability_status.in' => 'Le statut de disponibilité est invalide.',
            'page.min' => 'Le numéro de page ne peut pas être négatif.',
            'per_page.min' => 'Le nombre d’éléments doit être supérieur à zéro.',
            'per_page.max' => 'Vous ne pouvez pas demander plus de 50 favoris par page.',
        ];
    }
}
