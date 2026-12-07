<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PersonaRole;
use Database\Factories\PersonaMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * One row of a persona's management team: WHICH account may manage
 * the persona, and as WHAT.
 *
 * Ownership is a role, not a column on the persona: the account
 * holding the `owner` role owns the persona, and ownership moves by
 * changing roles (through an audited transfer, see
 * `PersonaOwnershipHistory`).
 *
 * @property int $id
 * @property int $persona_id
 * @property int $user_id
 * @property PersonaRole $role
 * @property string $status
 * @property Carbon|null $joined_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Persona $persona
 * @property-read User $user
 */
#[Fillable(['persona_id', 'user_id', 'role', 'status', 'joined_at'])]
class PersonaMember extends Pivot
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'persona_members';

    /**
     * The membership rows have their OWN auto-increment id (a
     * member is addressed by id in the management actions).
     *
     * @var bool
     */
    public $incrementing = true;

    /** @use HasFactory<PersonaMemberFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => PersonaRole::class,
            'joined_at' => 'datetime',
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether the membership currently grants access.
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Whether this membership is the owning one.
     */
    public function isOwner(): bool
    {
        return $this->role === PersonaRole::Owner;
    }
}
