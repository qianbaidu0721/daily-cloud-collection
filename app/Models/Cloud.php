<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Cloud extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'image_path',
        'mood',
        'mood_label',
        'location_city',
        'location_lat',
        'location_lng',
        'note',
        'cloud_type',
        'cloud_type_source',
        'cloud_type_confidence',
        'collect_date',
        'is_public',
        'public_caption',
        'public_mood',
        'sec_check_status',
        'sec_check_trace_id',
        'sec_check_label',
    ];

    protected function casts(): array
    {
        return [
            'mood' => 'integer',
            'is_public' => 'boolean',
            'public_mood' => 'integer',
            'location_lat' => 'decimal:7',
            'location_lng' => 'decimal:7',
            'cloud_type_confidence' => 'float',
            'sec_check_label' => 'integer',
            'collect_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * 获取图片完整访问 URL
     */
    public function getImageUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->image_path);
    }
}
