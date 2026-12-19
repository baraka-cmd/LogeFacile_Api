<?php

namespace App\Models\Legal;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class LegalDocumentVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'legal_document_id',
        'changed_by',
        'reviewed_by',
        'title',
        'slug',
        'type',
        'content',
        'version',
        'published_at',
        'effective_at',
        'reviewed_at',
        'review_note',
        'requires_acceptance',
        'is_active',
        'status',
        'created_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'effective_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'is_active' => 'boolean',
        'requires_acceptance' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function document()
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function reviewedBy()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
