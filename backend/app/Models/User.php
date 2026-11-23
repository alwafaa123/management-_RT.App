<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'household_id',
        'invitation_code_id',
        'name',
        'email',
        'phone_number',
        'password',
        'role',
        'admin_title',
        'account_status',
        'rejection_reason',
        'approved_by',
        'approved_at',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'active_household_lock',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'approved_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin' && $this->account_status === 'active';
    }

    public function isActiveWarga(): bool
    {
        return $this->role === 'warga' && $this->account_status === 'active' && $this->household_id !== null;
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_id');
    }

    public function invitationCode(): BelongsTo
    {
        return $this->belongsTo(InvitationCode::class, 'invitation_code_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function approvedUsers(): HasMany
    {
        return $this->hasMany(User::class, 'approved_by');
    }

    public function submittedPayments(): HasMany
    {
        return $this->hasMany(DuesPayment::class, 'submitted_by');
    }

    public function verifiedPayments(): HasMany
    {
        return $this->hasMany(DuesPayment::class, 'verified_by');
    }

    public function createdCashTransactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class, 'created_by');
    }

    public function aspirations(): HasMany
    {
        return $this->hasMany(Aspiration::class, 'user_id');
    }

    public function handledAspirations(): HasMany
    {
        return $this->hasMany(Aspiration::class, 'handled_by');
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_user_id');
    }
}
