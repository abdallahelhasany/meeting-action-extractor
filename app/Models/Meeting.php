<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Meeting extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'title', 'meeting_date', 'participants', 'source_name', 'transcript',
        'analyzer', 'analysis_status', 'analysis_error', 'analyzed_at',
    ];

    protected function casts(): array
    {
        return [
            'meeting_date' => 'immutable_date',
            'participants' => 'array',
            'analyzed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(MeetingLine::class)->orderBy('number');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExtractedItem::class);
    }
}
