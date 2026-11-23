<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashTransactionCategory extends Model
{
    use HasFactory;

    protected $table = 'cash_transaction_categories';

    protected $fillable = [
        'name',
        'type',
        'code',
        'is_system_locked',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_system_locked' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class, 'category_id');
    }
}
