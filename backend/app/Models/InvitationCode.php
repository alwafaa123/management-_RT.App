<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvitationCode extends Model
{
    use HasFactory;

    protected $table = 'invitation_codes';

    protected $fillable = [
        'code',
        'description',
        'household_id',
        'max_uses',
        'used_count',
        'expires_at',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function isValidForUse(?int $householdId = null): bool
    {
        if (!$this->is_active) {
            return false;
        }
        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }
        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return false;
        }
        if ($this->household_id !== null && $householdId !== null && $this->household_id !== $householdId) {
            return false;
        }
        return true;
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function registeredUsers(): HasMany
    {
        return $this->hasMany(User::class, 'invitation_code_id');
    }
}
