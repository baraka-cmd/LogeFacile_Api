<?php

namespace App\Http\Requests\Api\Admin;

use App\Models\VisitDispute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveVisitDisputeRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        return [
            'resolution' => ['required', 'string', Rule::in(VisitDispute::RESOLUTIONS)],
            'reason' => ['required', 'string', 'min:20', 'max:3000'],
            'notify_participants' => ['sometimes', 'boolean'],
        ];
    }
}