<?php

namespace App\Models;

use Database\Factories\PostInsightFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Insights lifetime di un post su un canale (Facebook, Instagram, LinkedIn).
 * Scritte dal worker Python, qui solo lettura. null = dato non fornito dalla
 * piattaforma (N/D), da non trattare come 0.
 */
#[Fillable([
    'post_id',
    'channel',
    'views',
    'reach',
    'reactions',
    'comments',
    'shares',
    'saves',
    'clicks',
    'fetched_at',
    'final',
])]
class PostInsight extends Model
{
    /** @use HasFactory<PostInsightFactory> */
    use HasFactory;

    /** Metriche del set comune, nell'ordine in cui si mostrano. */
    public const METRICS = ['views', 'reach', 'reactions', 'comments', 'shares', 'saves', 'clicks'];

    protected function casts(): array
    {
        return [
            'views' => 'integer',
            'reach' => 'integer',
            'reactions' => 'integer',
            'comments' => 'integer',
            'shares' => 'integer',
            'saves' => 'integer',
            'clicks' => 'integer',
            'fetched_at' => 'datetime',
            'final' => 'boolean',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
