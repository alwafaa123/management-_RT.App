<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AspirationCategory extends Model
{
    use HasFactory;

    protected $table = 'aspiration_categories';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'display_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function aspirations(): HasMany
    {
        return $this->hasMany(Aspiration::class, 'category_id');
    }
}
