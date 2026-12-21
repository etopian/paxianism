<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\MarkdownRenderer;
use Database\Factories\ResearchVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One VERSION of a research manuscript.
 *
 * Every submission and every revision writes one of these: a
 * snapshot of the title, the abstract and the body as they were
 * at that moment, plus the author's note about what changed.
 *
 * The trail is PUBLISHED beneath an accepted article, so a reader
 * can follow the work from its first submission to its published
 * form -- and see which revision answered which review.
 *
 * @property int $id
 * @property int $research_manuscript_id
 * @property int $version
 * @property string $title
 * @property string $abstract
 * @property string $body_markdown
 * @property string $body_html
 * @property string|null $change_note
 * @property int $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ResearchManuscript $manuscript
 * @property-read User $user
 * @property-read Collection<int, ResearchReview> $reviews
 */
#[Fillable([
    'research_manuscript_id',
    'version',
    'title',
    'abstract',
    'body_markdown',
    'body_html',
    'change_note',
    'user_id',
])]
class ResearchVersion extends Model
{
    /** @use HasFactory<ResearchVersionFactory> */
    use HasFactory;

    /**
     * Bootstrap the model: the rendered body is (re)built from
     * the markdown on every save.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $version): void {
            $version->body_html = app(MarkdownRenderer::class)->render(
                $version->body_markdown,
            );
        });
    }

    /**
     * The manuscript this version belongs to.
     *
     * @return BelongsTo<ResearchManuscript, $this>
     */
    public function manuscript(): BelongsTo
    {
        return $this->belongsTo(ResearchManuscript::class, 'research_manuscript_id');
    }

    /**
     * The account that wrote this version.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The reviews that were written against this version.
     *
     * @return HasMany<ResearchReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ResearchReview::class);
    }
}
