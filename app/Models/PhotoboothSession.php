<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PhotoboothSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'template_version_id',
        'operator_id',
        'status',
        'photo_count',
        'countdown_seconds',
        'started_at',
        'completed_at',
        'composition_disk',
        'composition_path',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'photo_count' => 'integer',
            'countdown_seconds' => 'integer',
            'metadata_json' => 'array',
        ];
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(StripTemplateVersion::class, 'template_version_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class, 'session_id')->orderBy('position');
    }

}
