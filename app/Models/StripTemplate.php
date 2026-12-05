<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class StripTemplate extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id',
        'name',
        'description',
        'canvas_json',
        'source_type',
        'is_active',
        'is_default',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'canvas_json' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(StripCategory::class, 'category_id');
    }

    public function elements(): HasMany
    {
        return $this->hasMany(StripElement::class, 'template_id')->orderBy('layer_order');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(StripAsset::class, 'template_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(StripTemplateVersion::class, 'template_id')->orderByDesc('version_number');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(StripTemplateVersion::class, 'template_id')->latestOfMany('version_number');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
