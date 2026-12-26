<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'name',
        'unit',
        'min_quantity',
    ];

    protected function casts(): array
    {
        return [
            'min_quantity' => 'integer',
        ];
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function currentStock(): int
    {
        return (int) $this->stockMovements()->where('change', '+')->sum('quantity')
             - (int) $this->stockMovements()->where('change', '-')->sum('quantity');
    }
}
