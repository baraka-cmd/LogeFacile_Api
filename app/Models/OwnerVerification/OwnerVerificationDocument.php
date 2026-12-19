<?php

namespace App\\Models\\OwnerVerification;

use App\\Models\\User;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class OwnerVerificationDocument extends Model
{
    protected $fillable = [
        'verification_case_id', 'supersedes_document_id', 'document_type', 'category',
        'storage_disk', 'storage_key', 'original_filename', 'mime_type', 'file_size',
        'checksum', 'scan_status', 'review_status', 'reviewed_by', 'reviewed_at',
        'review_reason', 'uploaded_at',
    ];

    protected $hidden = ['storage_disk', 'storage_key', 'checksum'];

    protected $casts = [
        'file_size' => 'integer',
        'reviewed_at' => 'datetime',
        'uploaded_at' => 'datetime',
    ];

    public function verificationCase(): BelongsTo
    {
        return $this->belongsTo(OwnerVerificationCase::class, 'verification_case_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_document_id');
    }
}
