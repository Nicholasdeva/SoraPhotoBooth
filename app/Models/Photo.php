<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Photo extends Model
{
    use HasFactory;

    protected $fillable = [
        'session_id',
        'position',
        'status',
        'original_disk',
        'original_path',
        'rendered_disk',
        'rendered_path',
        'captured_at',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'captured_at' => 'datetime',
            'metadata_json' => 'array',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PhotoboothSession::class, 'session_id');
    }
}
