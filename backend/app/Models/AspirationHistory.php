<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AspirationHistory extends Model
{
    use HasFactory;

    protected $table = 'aspiration_histories';

    public $timestamps = false;

    protected $fillable = [
        'aspiration_id',
        'changed_by',
        'old_status',
        'new_status',
        'response_note',
        'attachment_file_path',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function aspiration(): BelongsTo
    {
        return $this->belongsTo(Aspiration::class, 'aspiration_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
