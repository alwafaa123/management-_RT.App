<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DuesBill extends Model
{
    use HasFactory;

    protected $table = 'dues_bills';

    protected $fillable = [
        'bill_number',
        'dues_type_id',
        'household_id',
        'period_year',
        'period_month',
        'billing_event_code',
        'amount',
        'due_date',
        'status',
        'generation_method',
        'notes',
        'created_by',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'period_month' => 'integer',
            'amount' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'datetime',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DuesPayment::class, 'dues_bill_id')->orderBy('attempt_number', 'asc');
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(DuesBillSettlement::class, 'dues_bill_id');
    }
}
