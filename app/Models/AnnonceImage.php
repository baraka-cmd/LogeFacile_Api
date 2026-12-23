<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Services\Media\MediaStorageService;

class AnnonceImage extends Model
{
    protected $table = 'annonce_images';

    protected $fillable = [
        'annonce_id',
        'position',
        'image_path',
        'mime_type',
        'file_size',
        'width',
        'height',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'position' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
    ];

    protected $appends = ['url'];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'annonce_id');
    }

    public function getUrlAttribute(): string
    {
        return app(MediaStorageService::class)->url($this->image_path) ?? '';
    }
}
