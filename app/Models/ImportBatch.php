<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    protected $fillable = [
        'uploaded_by',
        'filename',
        'target_role',
        'mode',
        'total_rows',
        'created_count',
        'updated_count',
        'invalid_count',
        'skipped_count',
        'successful_records',
        'failed_records',
    ];

    public function errors(): HasMany
    {
        return $this->hasMany(ImportError::class);
    }

    public function rows(): HasMany
    {
        return $this->errors();
    }
}
