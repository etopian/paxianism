<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry of a persona's ownership trail.
 *
 * Ownership is never changed by flipping a `user_id` column: every
 * change is an explicit, audited transfer that writes a row here.
 * The row records who owned the persona before, who owns it now and
 * when the change happened.
 *
 * @property int $id
 * @property int $persona_id
 * @property int|null $previous_owner_id
 * @property int $new_owner_id
 * @property Carbon $transferred_at
 * @property-read Persona $persona
 * @property-read User|null $previousOwner
 * @property-read User $newOwner
 */
#[Fillable(['persona_id', 'previous_owner_id', 'new_owner_id', 'transferred_at'])]
class PersonaOwnershipHistory extends Model
{
    /**
     * The table is SINGULAR ("history" is a mass noun) -- it does
     * not follow Laravel's default plural guess.
     *
     * @var string
     */
    protected $table = 'persona_ownership_history';

    /**
     * The trail is append-only: a row has a single timestamp and no
     * updates.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transferred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function previousOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function newOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'new_owner_id');
    }
}
