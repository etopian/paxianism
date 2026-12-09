<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BuildsSearchPayload;
use App\Enums\PersonaRole;
use App\Enums\PersonaType;
use App\Support\MarkdownRenderer;
use App\Support\ProfileSections;
use Database\Factories\PersonaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A public musical identity.
 *
 * A persona is who publishes music and who is followed -- a solo
 * artist, a band, a producer, a label, a collective. The user
 * accounts behind it (see `PersonaMember`) are deliberately
 * invisible: nothing on the public site may reveal who manages a
 * persona.
 *
 * Every public piece of content belongs to a persona: tracks,
 * playlists and albums, comments, likes, reposts, follows, events,
 * articles and community posts.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property PersonaType $type
 * @property string|null $bio
 * @property string|null $location
 * @property string|null $avatar_path
 * @property string|null $banner_path
 * @property bool $is_verified
 * @property array<int, string>|null $hidden_sections
 * @property Carbon|null $blocked_at
 * @property int $tracks_count
 * @property int $followers_count
 * @property int $following_count
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $creator
 * @property-read Collection<int, PersonaMember> $memberships
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, PersonaInvitation> $invitations
 * @property-read Collection<int, PersonaOwnershipHistory> $ownershipHistory
 * @property-read Collection<int, Track> $tracks
 * @property-read Collection<int, Playlist> $playlists
 * @property-read Collection<int, Comment> $comments
 * @property-read Collection<int, Like> $likes
 * @property-read Collection<int, Repost> $reposts
 * @property-read Collection<int, Follow> $followerRows
 * @property-read Collection<int, Follow> $followingRows
 * @property-read Collection<int, Persona> $followers
 * @property-read Collection<int, Persona> $following
 * @property-read Collection<int, Event> $events
 * @property-read Collection<int, Article> $articles
 * @property-read Collection<int, ArticleRepost> $articleReposts
 * @property-read Collection<int, CommunityPost> $communityPosts
 * @property-read Collection<int, CommunityComment> $communityComments
 */
#[Fillable([
    'name',
    'slug',
    'type',
    'bio',
    'location',
    'avatar_path',
    'banner_path',
    'is_verified',
    'hidden_sections',
    'created_by',
])]
class Persona extends Model implements HasMedia
{
    /** @use HasFactory<PersonaFactory> */
    use BuildsSearchPayload, HasFactory, InteractsWithMedia, Searchable;

    /**
     * The media-library COLLECTION of the media
     * manager: the images a persona's manager
     * uploads to embed in the persona's content
     * (service bodies for now -- the editor image
     * button opens the manager). The files live
     * on the PUBLIC disk (they end up in public
     * pages), and the library belongs to the
     * PERSONA so every service the persona
     * publishes reuses the same images.
     */
    public const MEDIA_COLLECTION = 'media';

    /**
     * The banner every NEWLY created persona starts with (see
     * `App\Actions\Personas\CreatePersona`). The file ships with
     * the repo (`resources/images/default-profile-banner.jpg`)
     * and the migration
     * `2026_12_16_000001_add_default_persona_banner` places it at
     * this path on the public disk.
     *
     * The path is RESERVED: uploaded banners live at
     * `banners/{persona_id}.{ext}`, so nothing can collide with
     * it, and `App\Livewire\Actions\UpdatePersona` refuses to
     * delete it when a persona replaces or removes its banner --
     * one shared file serves every new profile.
     *
     * Removing a banner (the manage page's "remove") still nulls
     * `banner_path` on purpose: "I do not want a banner" is an
     * explicit choice, and the profile falls back to the stacked
     * hero.
     */
    public const DEFAULT_BANNER_PATH = 'banners/default.jpg';

    /**
     * Register the media collections. No image
     * conversions on purpose (for now): the
     * media manager renders thumbnails with CSS
     * (`object-cover`), and a queued conversion
     * would make the grid show broken thumbs
     * until the queue had run. Originals are
     * small uploads (validated by the editor).
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::MEDIA_COLLECTION)
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    /**
     * Bootstrap the model: derive a unique slug from the name when
     * the caller did not provide one.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $persona): void {
            if (empty($persona->slug)) {
                $persona->slug = static::generateUniqueSlug($persona->name);
            }

            if (empty($persona->type)) {
                $persona->type = PersonaType::Artist;
            }
        });

        static::saving(function (self $persona): void {
            // The free text never carries surrounding whitespace.
            //
            // It is shown in the header, on the profile, in the page
            // titles and in the search results: a trailing space
            // ("Ali ") is invisible in a form but visible in a title
            // ("Ali  | Paxianism"), and a trailing newline in a bio
            // ends up in the meta description.
            $persona->name = trim($persona->name);

            if (is_string($persona->bio)) {
                $persona->bio = trim($persona->bio);
            }

            if (is_string($persona->location)) {
                $persona->location = trim($persona->location);
            }
        });
    }

    /**
     * The payload the search index holds for a persona.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => (string) $this->getKey(),
            'name' => (string) $this->name,
            'slug' => (string) $this->slug,
            'bio' => (string) $this->bio,
            'location' => (string) $this->location,
            'type' => $this->type->value,
            'created_at' => $this->searchableTimestamp($this->created_at),
        ];
    }

    /**
     * A BLOCKED persona leaves the index: the block is a moderation
     * decision about the public identity, so the persona must not be
     * findable any more.
     */
    public function shouldBeSearchable(): bool
    {
        return ! $this->isBlocked();
    }

    /**
     * The rows the bulk import (`php artisan scout:import`) walks.
     *
     * @param  Builder<Persona>  $query
     * @return Builder<Persona>
     */
    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->whereNull('blocked_at');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PersonaType::class,
            'is_verified' => 'boolean',
            'blocked_at' => 'datetime',
            'hidden_sections' => 'array',
            'tracks_count' => 'integer',
            'followers_count' => 'integer',
            'following_count' => 'integer',
        ];
    }

    /**
     * Use the slug as the route key -- a persona's URL is
     * `/p/{slug}`.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /*
    |--------------------------------------------------------------------------
    | Profile sections
    |--------------------------------------------------------------------------
    |
    | A profile is a stack of tabs, and the artist decides which of
    | them are shown (see `App\Support\ProfileSections`). The
    | switched-off sections are stored -- not the visible ones -- so
    | a section added to the app later shows up by default.
    |
    */

    /**
     * The slugs of the sections the persona switched off.
     *
     * @return array<int, string>
     */
    public function hiddenSectionSlugs(): array
    {
        $hidden = $this->hidden_sections;

        if (! is_array($hidden)) {
            return [];
        }

        // Only the sections the app knows about count: a stale slug
        // (a section that was renamed) must not hide anything.
        return array_values(array_intersect(
            array_map('strval', $hidden),
            ProfileSections::slugs(),
        ));
    }

    /**
     * Whether the persona shows the given section.
     *
     * The LANDING tab ("All") shows the tracks, so it goes with
     * the "Tracks" section: switching the tracks off takes the
     * landing tab with it.
     */
    public function sectionVisible(string $slug): bool
    {
        if ($slug === 'all') {
            return $this->sectionVisible('tracks');
        }

        return ! in_array($slug, $this->hiddenSectionSlugs(), true);
    }

    /*
    |--------------------------------------------------------------------------
    | Moderation (blocking)
    |--------------------------------------------------------------------------
    */

    /**
     * Whether the persona is BLOCKED by moderation.
     *
     * A blocked persona is the public-identity counterpart of a
     * suspended account: the profile page 404s for everybody except
     * its managing accounts and the `moderate-content` holders, and
     * its content is hidden from every public feed (the
     * `persona_not_blocked` global scope on `Track`, plus explicit
     * filters on the persona listings). The persona keeps all of its
     * data and its owners keep full access.
     */
    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * May this viewer see the persona's public surfaces while it is
     * blocked?
     *
     * An UNBLOCKED persona is visible to everybody. A BLOCKED one is
     * visible only to its managing accounts (they must still reach
     * their own content and understand why it vanished from the
     * feeds) and to the accounts holding `moderate-content` (the
     * reviewers have to see what they blocked).
     */
    public function visibleTo(?User $viewer = null): bool
    {
        if (! $this->isBlocked()) {
            return true;
        }

        if ($viewer === null) {
            return false;
        }

        // The `moderate-content` permission is read by the policy
        // (`PersonaPolicy::moderate`) and nowhere else.
        return $this->isManagedBy($viewer)
            || Gate::forUser($viewer)->allows('moderate', self::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Identity helpers
    |--------------------------------------------------------------------------
    */

    /**
     * The initials shown when the persona has no avatar.
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * The bio rendered as SAFE HTML. The bio is
     * user-supplied MARKDOWN (bold, italics, links,
     * lists -- whatever CommonMark knows), rendered
     * through `App\Support\MarkdownRenderer` --
     * the ONLY sanctioned markdown path (it escapes
     * raw HTML and strips unsafe links, so the
     * output may go into a Blade view with
     * `{!! !!}`). Plain text keeps working: a bio
     * without markdown syntax renders as a single
     * paragraph.
     */
    public function bioHtml(): string
    {
        return app(MarkdownRenderer::class)->render($this->bio);
    }

    /**
     * The bio as ONE PLAIN SENTENCE for the header's
     * short description. The markdown is rendered
     * and stripped to text (no tags, no syntax),
     * whitespace collapses to single spaces, and the
     * FIRST sentence wins -- the header shows a
     * tidy one-liner and the "...more" control
     * opens the About modal for the rest.
     */
    public function bioExcerpt(): string
    {
        $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags(app(MarkdownRenderer::class)->render($this->bio))));

        if ($plain === '') {
            return '';
        }

        // The first sentence: everything up to the first
        // sentence mark followed by a space or the end of
        // the text. A bio without any sentence mark keeps
        // its whole (capped) text.
        if (preg_match('/^.*?[.!?]+(?:\s|$)/u', $plain, $matches) === 1) {
            $plain = trim($matches[0]);
        }

        return Str::limit($plain, 160);
    }

    /**
     * Cache-busting version for the avatar image, suitable for
     * passing as the second argument to `StorageUrl::public()`.
     *
     * Mirrors what the account avatar used to do: the file is
     * stored at a deterministic path (`avatars/{persona_id}.{ext}`),
     * so the URL never changes and the browser needs a cache-buster
     * after a fresh upload.
     */
    public function avatarVersion(): ?int
    {
        return $this->imageVersion($this->avatar_path);
    }

    /**
     * Cache-busting version for the banner image. Mirrors
     * `avatarVersion()`.
     */
    public function bannerVersion(): ?int
    {
        return $this->imageVersion($this->banner_path);
    }

    /**
     * The last-modified timestamp of a stored image, falling back to
     * the model's `updated_at` when the file is missing.
     */
    private function imageVersion(?string $path): ?int
    {
        if ($path === null || $path === '') {
            return null;
        }

        $disk = Storage::disk('public');

        if ($disk->exists($path)) {
            $mtime = $disk->lastModified($path);

            if ($mtime) {
                return (int) $mtime;
            }
        }

        return $this->updated_at?->getTimestamp();
    }

    /*
    |--------------------------------------------------------------------------
    | The management team
    |--------------------------------------------------------------------------
    */

    /**
     * The membership rows (one per manager).
     *
     * @return HasMany<PersonaMember, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(PersonaMember::class);
    }

    /**
     * The accounts that may manage this persona. The pivot carries
     * the role and the status.
     *
     * @return BelongsToMany<User, $this, PersonaMember, 'pivot'>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'persona_members')
            ->using(PersonaMember::class)
            ->withPivot(['role', 'status', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * The invitations that were sent for this persona.
     *
     * @return HasMany<PersonaInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(PersonaInvitation::class);
    }

    /**
     * The ownership trail: who owned the persona, and when it moved.
     *
     * @return HasMany<PersonaOwnershipHistory, $this>
     */
    public function ownershipHistory(): HasMany
    {
        return $this->hasMany(PersonaOwnershipHistory::class)->orderByDesc('transferred_at');
    }

    /**
     * The account that created the persona. It is NOT necessarily
     * the owner -- ownership can be transferred.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The membership row of an account, or null when the account
     * does not manage this persona.
     */
    public function membershipFor(User $user): ?PersonaMember
    {
        return $this->memberships
            ->firstWhere('user_id', $user->id)
            ?? $this->memberships()->where('user_id', $user->id)->first();
    }

    /**
     * The role an account holds in this persona, or null when the
     * account does not manage it.
     */
    public function roleFor(User $user): ?PersonaRole
    {
        $membership = $this->membershipFor($user);

        if ($membership === null || ! $membership->isActive()) {
            return null;
        }

        return $membership->role;
    }

    /**
     * Whether an account may manage this persona at all.
     */
    public function isManagedBy(User $user): bool
    {
        return $this->roleFor($user) !== null;
    }

    /**
     * Whether an account holds the given role in this persona.
     */
    public function hasRole(User $user, PersonaRole $role): bool
    {
        return $this->roleFor($user) === $role;
    }

    /**
     * Send a notification to every account that manages this
     * persona.
     *
     * The notifications are ACCOUNT level (they land in the bell of
     * the people who run the persona), while the content they talk
     * about belongs to the persona.
     *
     * A manager who ALSO manages the acting persona is skipped: an
     * account that likes a track with one of its own personas
     * should not be told about it by another of its personas.
     *
     * @param  Notification  $notification
     */
    public function notifyManagers(object $notification, ?self $actor = null): void
    {
        $members = $this->members()
            ->wherePivot('status', PersonaMember::STATUS_ACTIVE)
            ->get();

        foreach ($members as $member) {
            if ($actor !== null && $actor->isManagedBy($member)) {
                continue;
            }

            $member->notify($notification);
        }
    }

    /**
     * Whether one of this persona's managers already received a
     * notification of the given type carrying the given payload keys
     * within the last hours.
     *
     * Used to keep a repeated action (toggling a vote, re-posting a
     * comment) from spamming the team.
     *
     * @param  array<string, mixed>  $match
     */
    public function managersWereNotifiedRecently(string $type, array $match, int $hours = 24): bool
    {
        $userIds = $this->members()
            ->wherePivot('status', PersonaMember::STATUS_ACTIVE)
            ->pluck('users.id')
            ->all();

        if ($userIds === []) {
            return false;
        }

        $notifications = DB::table('notifications')
            ->where('notifiable_type', (new User)->getMorphClass())
            ->whereIn('notifiable_id', $userIds)
            ->where('type', $type)
            ->where('created_at', '>', now()->subHours($hours))
            ->pluck('data');

        foreach ($notifications as $raw) {
            $data = json_decode((string) $raw, true);

            if (! is_array($data)) {
                continue;
            }

            $matches = true;

            foreach ($match as $key => $value) {
                if (($data[$key] ?? null) !== $value) {
                    $matches = false;

                    break;
                }
            }

            if ($matches) {
                return true;
            }
        }

        return false;
    }

    /**
     * The owner: the account holding the `owner` role.
     */
    public function owner(): ?User
    {
        $membership = $this->memberships()
            ->where('role', PersonaRole::Owner->value)
            ->where('status', 'active')
            ->first();

        return $membership?->user;
    }

    /**
     * The membership row of the owner.
     */
    public function ownerMembership(): ?PersonaMember
    {
        return $this->memberships()
            ->where('role', PersonaRole::Owner->value)
            ->where('status', 'active')
            ->first();
    }

    /**
     * The account id of the owner (null while the persona is
     * being created -- the owner membership is written in the
     * same transaction).
     */
    public function ownerId(): ?int
    {
        return $this->ownerMembership()?->user_id;
    }

    /*
    |--------------------------------------------------------------------------
    | Content
    |--------------------------------------------------------------------------
    */

    /**
     * @return HasMany<Track, $this>
     */
    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class);
    }

    /**
     * @return HasMany<Playlist, $this>
     */
    public function playlists(): HasMany
    {
        return $this->hasMany(Playlist::class);
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * @return HasMany<Like, $this>
     */
    public function likes(): HasMany
    {
        return $this->hasMany(Like::class);
    }

    /**
     * The tracks this persona has liked.
     *
     * @return BelongsToMany<Track, $this>
     */
    public function likedTracks(): BelongsToMany
    {
        return $this->belongsToMany(Track::class, 'likes')->withTimestamps();
    }

    /**
     * @return HasMany<Repost, $this>
     */
    public function reposts(): HasMany
    {
        return $this->hasMany(Repost::class);
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /**
     * The services this persona offers.
     *
     * @return HasMany<Service, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * @return HasMany<ArticleRepost, $this>
     */
    public function articleReposts(): HasMany
    {
        return $this->hasMany(ArticleRepost::class);
    }

    /**
     * @return HasMany<CommunityPost, $this>
     */
    public function communityPosts(): HasMany
    {
        return $this->hasMany(CommunityPost::class);
    }

    /**
     * @return HasMany<CommunityComment, $this>
     */
    public function communityComments(): HasMany
    {
        return $this->hasMany(CommunityComment::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Follows
    |--------------------------------------------------------------------------
    |
    | Followers follow PERSONAS, never accounts: following a band
    | must not subscribe anybody to the other projects of the people
    | who manage it.
    |
    */

    /**
     * The follow rows where this persona is the followed side.
     *
     * @return HasMany<Follow, $this>
     */
    public function followerRows(): HasMany
    {
        return $this->hasMany(Follow::class, 'followed_persona_id');
    }

    /**
     * The follow rows where this persona is the follower.
     *
     * @return HasMany<Follow, $this>
     */
    public function followingRows(): HasMany
    {
        return $this->hasMany(Follow::class, 'follower_persona_id');
    }

    /**
     * The personas following this one.
     *
     * @return BelongsToMany<Persona, $this>
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'follows', 'followed_persona_id', 'follower_persona_id')
            ->withTimestamps();
    }

    /**
     * Notify the accounts behind the personas that follow this
     * one.
     *
     * A follower is a PERSONA, so the notification is sent to the
     * accounts that manage it -- the same way the persona's own
     * notifications work.
     *
     * Two groups never hear about it:
     *
     *  - the accounts that manage THIS persona (the artist
     *    announces their own event; they know about it already),
     *  - the accounts that manage the actor's persona (they are the
     *    ones who posted it).
     *
     * @param  Notification  $notification
     */
    public function notifyFollowers(object $notification, ?self $actor = null): void
    {
        $followers = $this->followers()
            ->where('personas.id', '!=', $this->id)
            ->get();

        if ($followers->isEmpty()) {
            return;
        }

        // The accounts that manage this persona: they are the
        // artist, they do not need to be told about their own
        // announcement.
        $ownManagers = $this->members()
            ->wherePivot('status', PersonaMember::STATUS_ACTIVE)
            ->pluck('users.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        // The accounts that manage the actor's persona: they are
        // the ones who posted the event.
        $actorManagers = $actor !== null
            ? $actor->members()
                ->wherePivot('status', PersonaMember::STATUS_ACTIVE)
                ->pluck('users.id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all()
            : [];

        $skip = array_values(array_unique([...$ownManagers, ...$actorManagers]));

        foreach ($followers as $follower) {
            $members = $follower->members()
                ->wherePivot('status', PersonaMember::STATUS_ACTIVE)
                ->get();

            foreach ($members as $member) {
                if (in_array((int) $member->id, $skip, true)) {
                    continue;
                }

                $member->notify($notification);
            }
        }
    }

    /**
     * The personas this one follows.
     *
     * @return BelongsToMany<Persona, $this>
     */
    public function following(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'follows', 'follower_persona_id', 'followed_persona_id')
            ->withTimestamps();
    }

    /**
     * Scope: only the verified personas.
     *
     * @param  Builder<Persona>  $query
     * @return Builder<Persona>
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('is_verified', true);
    }

    /**
     * Generate a unique slug from a display name.
     *
     * Mirrors the slug uniqueness pattern used by `Track` / `Team` /
     * `Playlist`: `midnight-echoes`, then `midnight-echoes-2`, ...
     */
    public static function generateUniqueSlug(string $name, ?int $excludeId = null): string
    {
        $defaultSlug = Str::slug($name);
        $defaultSlug = $defaultSlug !== '' ? $defaultSlug : 'persona';

        $query = static::query()
            ->where(function ($query) use ($defaultSlug): void {
                $query->where('slug', $defaultSlug)
                    ->orWhere('slug', 'like', $defaultSlug.'-%');
            });

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        $existing = $query->pluck('slug');

        $maxSuffix = $existing
            ->map(function (string $slug) use ($defaultSlug): ?int {
                if ($slug === $defaultSlug) {
                    return 0;
                }

                if (preg_match('/^'.preg_quote($defaultSlug, '/').'-(\d+)$/', $slug, $matches)) {
                    return (int) $matches[1];
                }

                return null;
            })
            ->filter(fn (?int $suffix): bool => $suffix !== null)
            ->max() ?? 0;

        return $existing->isEmpty()
            ? $defaultSlug
            : $defaultSlug.'-'.($maxSuffix + 1);
    }
}
