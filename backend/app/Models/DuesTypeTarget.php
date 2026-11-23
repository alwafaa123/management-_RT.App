<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DuesTypeTarget extends Model
{
    use HasFactory;

    protected $table = 'dues_type_targets';

    protected $fillable = [
        'dues_type_id',
        'household_id',
        'custom_amount',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'custom_amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function duesType(): BelongsTo
    {
        return $this->belongsTo(DuesType::class, 'dues_type_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_id');
    }
}
