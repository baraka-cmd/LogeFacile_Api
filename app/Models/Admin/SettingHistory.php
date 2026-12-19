<?php

namespace App\Models\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class SettingHistory extends Model
{
    public $timestamps = false;

    protected $table = 'setting_history';

    protected $fillable = [
        'setting_key',
        'old_value',
        'new_value',
        'reason',
        'change_type',
        'effective_at',
        'status',
        'changed_by',
        'created_at',
    ];

    protected $casts = [
        'effective_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
