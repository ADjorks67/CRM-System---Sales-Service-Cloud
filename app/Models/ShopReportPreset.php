<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\ShopReportPresetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'user_id',
    'name',
    'report_key',
    'filters',
])]
class ShopReportPreset extends Model
{
    /** @use HasFactory<ShopReportPresetFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'filters' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
