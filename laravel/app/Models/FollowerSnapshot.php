<?php

namespace App\Models;

use Database\Factories\FollowerSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Follower di un account su un canale, una riga al giorno (scritta dal worker Python).
 * followers null = lettura del giorno fallita: da saltare quando si leggono i dati.
 */
#[Fillable(['user_id', 'channel', 'date', 'followers'])]
class FollowerSnapshot extends Model
{
    /** @use HasFactory<FollowerSnapshotFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'followers' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
