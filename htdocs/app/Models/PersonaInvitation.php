<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PersonaRole;
use Database\Factories\PersonaInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An invitation to join a persona's management team.
 *
 * An invitation is addressed either at an existing account
 * (`invited_user_id`) or at an email address (`invited_email`) that
 * may not have an account yet. It carries the role the invitee
 * would get and a single-use token.
 *
 * Accepting creates a `PersonaMember` row; declining (or letting it
 * expire) leaves the team untouched.
 *
 * @property int $id
 * @property int $persona_id
 * @property int $invited_by
 * @property int|null $invited_user_id
 * @property string|null $invited_email
 * @property PersonaRole $role
 * @property string $token
 * @property string $status
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Persona $persona
 * @property-read User|null $inviter
 * @property-read User|null $invitedUser
 */
#[Fillable([
    'persona_id',
    'invited_by',
    'invited_user_id',
    'invited_email',
    'role',
    'token',
    'status',
    'expires_at',
])]
class PersonaInvitation extends Model
{
    /** @use HasFactory<PersonaInvitationFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_CANCELLED = 'cancelled';

    /** How long an invitation stays valid. */
    public const LIFETIME_DAYS = 14;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => PersonaRole::class,
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Mint a fresh invitation with a token and an expiry.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function mint(array $attributes): self
    {
        return self::create([
            ...$attributes,
            'token' => Str::random(48),
            'status' => self::STATUS_PENDING,
            'expires_at' => now()->addDays(self::LIFETIME_DAYS),
        ]);
    }

    /**
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * The account that sent the invitation.
     *
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * The invited account, when the invitation names one.
     *
     * @return BelongsTo<User, $this>
     */
    public function invitedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_user_id');
    }

    /**
     * Whether the invitation can still be answered.
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * Scope: the invitations that can still be answered.
     *
     * @param  Builder<PersonaInvitation>  $query
     * @return Builder<PersonaInvitation>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_PENDING)
            ->where(fn (Builder $inner): Builder => $inner
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', now()));
    }

    /**
     * The address the invitation is for: the invited account's
     * email, or the email the invitation was sent to.
     */
    public function targetEmail(): ?string
    {
        return $this->invited_email ?? $this->invitedUser?->email;
    }
}
