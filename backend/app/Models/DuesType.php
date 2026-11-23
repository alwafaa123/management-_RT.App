<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DuesType extends Model
{
    use HasFactory;

    protected $table = 'dues_types';

    protected $fillable = [
        'name',
        'description',
        'default_amount',
        'billing_cycle',
        'due_day_of_month',
        'target_scope',
        'auto_generate',
        'apply_to_new_households',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'default_amount' => 'decimal:2',
            'due_day_of_month' => 'integer',
            'auto_generate' => 'boolean',
            'apply_to_new_households' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(DuesTypeTarget::class, 'dues_type_id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(DuesBill::class, 'dues_type_id');
    }
}
