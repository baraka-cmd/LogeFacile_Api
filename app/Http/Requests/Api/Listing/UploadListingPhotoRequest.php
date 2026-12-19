<?php

namespace App\Http\Requests\Api\Listing;

use App\Models\Admin\Setting;
use Illuminate\Foundation\Http\FormRequest;

class UploadListingPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $listing = $this->route('listing');
        return $listing !== null
            && $this->user() !== null
            && $this->user()->can('update', $listing);
    }

    public function rules(): array
    {
        return [
            'photo' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.max(256, (int) Setting::get('real_estate.max_image_size_kb', 5120)),
                'dimensions:min_width=300,min_height=200',
            ],
        ];
    }
}
