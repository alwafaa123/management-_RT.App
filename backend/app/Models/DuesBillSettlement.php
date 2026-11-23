<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DuesBillSettlement extends Model
{
    use HasFactory;

    protected $table = 'dues_bill_settlements';

    protected $fillable = [
        'dues_bill_id',
        'dues_payment_id',
        'receipt_number',
        'receipt_file_path',
        'receipt_issued_at',
    ];

    protected function casts(): array
    {
        return [
            'receipt_issued_at' => 'datetime',
        ];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(DuesBill::class, 'dues_bill_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(DuesPayment::class, 'dues_payment_id');
    }

    public function cashTransaction(): HasOne
    {
        return $this->hasOne(CashTransaction::class, 'settlement_id');
    }
}
