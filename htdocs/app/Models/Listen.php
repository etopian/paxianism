<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ListenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A single playback event. Used to dedupe play-count increments
 * (a 30 s listen counts once per user/session, not once per page
 * reload). The Track model's `plays_count` is the denormalised
 * counter; this row is the source of truth for analytics.
 *
 * @property int $id
 * @property int $track_id
 * @property int|null $user_id
 * @property string|null $session_token
 * @property Carbon $played_at
 * @property string|null $country_code
 * @property string|null $city
 * @property string|null $source
 * @property string|null $referrer_host
 * @property-read Track $track
 * @property-read User|null $user
 */
#[Fillable([
    'track_id',
    'user_id',
    'session_token',
    'played_at',
    'country_code',
    'city',
    'source',
    'referrer_host',
])]
class Listen extends Model
{
    /** @use HasFactory<ListenFactory> */
    use HasFactory;

    protected static function boot(): void
    {
        parent::boot();

        // Bump the track's denormalised plays_count on first record
        // per (user or session). The RecordListen action handles
        // dedupe at the application layer; this is just the counter.
        static::created(function (self $listen): void {
            $listen->track()->increment('plays_count');
        });
    }

    public $timestamps = false;

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'played_at' => 'datetime',
        ];
    }
}
