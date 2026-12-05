<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class StripAsset extends Model
{
    use HasFactory;

    protected $fillable = [
        'template_id',
        'asset_type',
        'disk',
        'path',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'sha256',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (StripAsset $asset): void {
            if ($asset->versions()->exists()) {
                throw new LogicException('An asset referenced by a template version is immutable.');
            }
        });

        static::deleting(function (StripAsset $asset): void {
            if ($asset->versions()->exists()) {
                throw new LogicException('An asset referenced by a template version cannot be deleted.');
            }
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(StripTemplate::class, 'template_id');
    }

    public function elements(): HasMany
    {
        return $this->hasMany(StripElement::class, 'asset_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(StripTemplateVersion::class, 'overlay_asset_id');
    }
}
