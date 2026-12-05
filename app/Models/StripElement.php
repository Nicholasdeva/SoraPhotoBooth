<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StripElement extends Model
{
    use HasFactory;

    protected $fillable = [
        'template_id',
        'asset_id',
        'element_type',
        'name',
        'layer_order',
        'config_json',
    ];

    protected function casts(): array
    {
        return [
            'layer_order' => 'integer',
            'config_json' => 'array',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(StripTemplate::class, 'template_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(StripAsset::class, 'asset_id');
    }
}
