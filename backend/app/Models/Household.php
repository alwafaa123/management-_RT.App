<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Household extends Model
{
    use HasFactory;

    protected $table = 'households';

    protected $fillable = [
        'house_number',
        'block_rt_note',
        'kk_number_encrypted',
        'nik_head_encrypted',
        'kk_number_hash',
        'head_of_family_name',
        'residence_status',
        'is_billable',
    ];

    protected $hidden = [
        'kk_number_encrypted',
        'nik_head_encrypted',
        'kk_number_hash',
    ];

    protected function casts(): array
    {
        return [
            'kk_number_encrypted' => 'encrypted',
            'nik_head_encrypted' => 'encrypted',
            'is_billable' => 'boolean',
        ];
    }

    /**
     * Boot model untuk otomatis mengisi SHA-256 hash Nomor KK saat disimpan.
     */
    protected static function booted(): void
    {
        static::saving(function (Household $household) {
            if ($household->isDirty('kk_number_encrypted') && !empty($household->kk_number_encrypted)) {
                $normalizedKk = preg_replace('/\D/', '', (string) $household->kk_number_encrypted);
                $household->kk_number_hash = hash('sha256', $normalizedKk);
            }
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'household_id');
    }

    public function activePrimaryUser(): HasOne
    {
        return $this->hasOne(User::class, 'household_id')
            ->where('role', 'warga')
            ->where('account_status', 'active');
    }

    public function invitationCodes(): HasMany
    {
        return $this->hasMany(InvitationCode::class, 'household_id');
    }

    public function duesTypeTargets(): HasMany
    {
        return $this->hasMany(DuesTypeTarget::class, 'household_id');
    }

    public function duesBills(): HasMany
    {
        return $this->hasMany(DuesBill::class, 'household_id');
    }

    public function aspirations(): HasMany
    {
        return $this->hasMany(Aspiration::class, 'household_id');
    }
}
