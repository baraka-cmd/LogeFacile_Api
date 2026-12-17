<?php

namespace App\Http\Requests\Api\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateProfileRequest extends FormRequest
{
    /**
     * Autoriser la requête
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Règles de validation pour la mise à jour du profil
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'sometimes|required|string|max:255',
            'phone' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^\+?[0-9][0-9\s\-().]{7,19}$/',
            ],
            'public_phone' => [
                'nullable',
                'string',
                'max:20',
                'required_if:contact_phone_visible,true',
                'regex:/^\+?[0-9][0-9\s\-().]{7,19}$/',
            ],
            'contact_phone_visible' => 'sometimes|boolean',
            'first_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'birth_date' => 'nullable|date|before:today',
            'gender' => 'nullable|in:male,female,other',
            'country' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'address' => 'nullable|string|max:500',
            'language' => 'nullable|string|max:10',
            'currency' => 'nullable|string|max:10',
        ];
    }

    /**
     * Messages d'erreur personnalisés
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.string' => 'Le nom doit être une chaîne de caractères',
            'name.max' => 'Le nom ne peut pas dépasser 255 caractères',

            'phone.string' => 'Le téléphone doit être une chaîne de caractères',
            'phone.max' => 'Le téléphone ne peut pas dépasser 20 caractères',
            'public_phone.string' => 'Le téléphone public doit être une chaîne de caractères',
            'public_phone.max' => 'Le téléphone public ne peut pas dépasser 20 caractères',
            'contact_phone_visible.boolean' => 'La visibilité du téléphone doit être vraie ou fausse',

            'first_name.string' => 'Le prénom doit être une chaîne de caractères',
            'first_name.max' => 'Le prénom ne peut pas dépasser 100 caractères',

            'last_name.string' => 'Le nom de famille doit être une chaîne de caractères',
            'last_name.max' => 'Le nom de famille ne peut pas dépasser 100 caractères',

            'birth_date.date' => 'La date de naissance est invalide',
            'birth_date.before' => 'La date de naissance doit être dans le passé',

            'gender.in' => 'Le genre doit être : male, female ou other',

            'country.string' => 'Le pays doit être une chaîne de caractères',
            'country.max' => 'Le pays ne peut pas dépasser 100 caractères',

            'city.string' => 'La ville doit être une chaîne de caractères',
            'city.max' => 'La ville ne peut pas dépasser 100 caractères',

            'address.string' => 'L\'adresse doit être une chaîne de caractères',
            'address.max' => 'L\'adresse ne peut pas dépasser 500 caractères',

            'language.string' => 'La langue doit être une chaîne de caractères',
            'language.max' => 'La langue ne peut pas dépasser 10 caractères',

            'currency.string' => 'La devise doit être une chaîne de caractères',
            'currency.max' => 'La devise ne peut pas dépasser 10 caractères',
        ];
    }

    /**
     * Personnaliser la réponse en cas de validation échouée
     *
     * @throws HttpResponseException
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $validator->errors(),
            ], 422)
        );
    }

    /**
     * Préparer les données pour la validation
     */
    protected function prepareForValidation(): void
    {
        // Nettoyer les champs texte
        $textFields = [
            'name',
            'first_name',
            'last_name',
            'country',
            'city',
            'address',
            'language',
            'currency',
            'phone',
            'public_phone',
        ];

        foreach ($textFields as $field) {
            if ($this->has($field) && is_string($this->$field)) {
                $this->merge([
                    $field => trim($this->$field),
                ]);
            }
        }
    }

    /**
     * Récupérer les données validées pour la mise à jour du profil
     */
    public function validatedProfileData(): array
    {
        return array_filter([
            'phone' => $this->phone ?? null,
            'public_phone' => $this->public_phone ?? null,
            'contact_phone_visible' => $this->has('contact_phone_visible')
                ? (bool) $this->contact_phone_visible
                : null,
            'first_name' => $this->first_name ?? null,
            'last_name' => $this->last_name ?? null,
            'birth_date' => $this->birth_date ?? null,
            'gender' => $this->gender ?? null,
            'country' => $this->country ?? null,
            'city' => $this->city ?? null,
            'address' => $this->address ?? null,
            'language' => $this->language ?? null,
            'currency' => $this->currency ?? null,
        ], function ($value) {
            return $value !== null;
        });
    }
}
