<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DuesPayment extends Model
{
    use HasFactory;

    protected $table = 'dues_payments';

    protected $fillable = [
        'dues_bill_id',
        'submitted_by',
        'attempt_number',
        'paid_amount',
        'payment_date',
        'payment_channel',
        'sender_account_name',
        'proof_file_path',
        'proof_original_name',
        'proof_mime_type',
        'proof_file_size',
        'verification_status',
        'verified_by',
        'verified_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'paid_amount' => 'decimal:2',
            'payment_date' => 'date',
            'proof_file_size' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * Memeriksa apakah nominal pembayaran sama persis dengan nominal tagihan (Full & Exact Payment).
     */
    public function isExactAmountMatch(): bool
    {
        if (!$this->relationLoaded('bill') && !$this->bill) {
            return false;
        }
        return bccomp((string) $this->paid_amount, (string) $this->bill->amount, 2) === 0;
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(DuesBill::class, 'dues_bill_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(DuesBillSettlement::class, 'dues_payment_id');
    }
}
