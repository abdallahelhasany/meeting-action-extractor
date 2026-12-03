<?php

namespace App\Models;

use App\Enums\ItemKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExtractedItem extends Model
{
    use SoftDeletes;

    public const ORIGIN_EXTRACTED = 'extracted';

    public const ORIGIN_MANUAL = 'manual';

    protected $fillable = [
        'meeting_id', 'kind', 'text', 'owner', 'due_date', 'due_phrase', 'source_line',
        'origin', 'is_edited', 'original', 'confidence',
    ];

    protected function casts(): array
    {
        return [
            'kind' => ItemKind::class,
            'due_date' => 'immutable_date',
            'is_edited' => 'boolean',
            'original' => 'array',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function isManual(): bool
    {
        return $this->origin === self::ORIGIN_MANUAL;
    }
}
