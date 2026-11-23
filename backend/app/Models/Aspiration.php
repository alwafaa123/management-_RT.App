<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Aspiration extends Model
{
    use HasFactory;

    protected $table = 'aspirations';

    protected $fillable = [
        'ticket_number',
        'user_id',
        'household_id',
        'category_id',
        'submission_type',
        'title',
        'description',
        'location_detail',
        'photo_file_path',
        'photo_original_name',
        'photo_mime_type',
        'photo_file_size',
        'status',
        'latest_admin_response',
        'rejection_reason',
        'handled_by',
        'handled_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'photo_file_size' => 'integer',
            'handled_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AspirationCategory::class, 'category_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(AspirationHistory::class, 'aspiration_id')->orderBy('created_at', 'asc');
    }
}
