<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class StripTemplateVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'template_id',
        'version_number',
        'name_snapshot',
        'category_name_snapshot',
        'source_type_snapshot',
        'design_json',
        'overlay_asset_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'design_json' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Template versions are immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Template versions cannot be deleted.');
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(StripTemplate::class, 'template_id')->withTrashed();
    }

    public function overlayAsset(): BelongsTo
    {
        return $this->belongsTo(StripAsset::class, 'overlay_asset_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function photoboothSessions(): HasMany
    {
        return $this->hasMany(PhotoboothSession::class, 'template_version_id');
    }
}
