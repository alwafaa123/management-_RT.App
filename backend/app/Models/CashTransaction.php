<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CashTransaction extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'cash_transactions';

    protected $fillable = [
        'reference_number',
        'category_id',
        'transaction_type',
        'source_type',
        'settlement_id',
        'reversal_of_transaction_id',
        'transaction_date',
        'amount',
        'title',
        'description',
        'attachment_file_path',
        'attachment_original_name',
        'attachment_mime_type',
        'attachment_file_size',
        'status',
        'voided_reason',
        'voided_by',
        'voided_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'amount' => 'decimal:2',
            'attachment_file_size' => 'integer',
            'voided_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CashTransactionCategory::class, 'category_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DuesBillSettlement::class, 'settlement_id');
    }

    public function reversedTransaction(): BelongsTo
    {
        return $this->belongsTo(CashTransaction::class, 'reversal_of_transaction_id');
    }

    public function reversalEntry(): HasOne
    {
        return $this->hasOne(CashTransaction::class, 'reversal_of_transaction_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
