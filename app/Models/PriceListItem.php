<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\PriceListItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tenant_id', 'job_type', 'label', 'unit_price', 'unit', 'is_active'])]
class PriceListItem extends Model
{
    /** @use HasFactory<PriceListItemFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
