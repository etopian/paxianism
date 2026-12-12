<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Enums\TrackLicense;
use App\Jobs\ProcessTrackAudio;
use App\Models\Genre;
use App\Models\Track;
use App\Rules\NoSelfReference;
use App\Rules\SupportedAudioMime;
use App\Rules\SupportedImageMime;
use App\Support\ActingPersona;
use App\Support\AudioMetadata;
use App\Support\CoverThumbs;
use App\Support\StorageQuota;
use App\Support\Throttle;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * Full-page upload form. Validates input, persists the audio + optional
 * cover to the public disk, creates a Track row, dispatches the background
 * processing job, and redirects to the track page.
 *
 * The form mirrors the SoundCloud upload form:
 *
 *   - artwork (the cover image)
 *   - title, permalink ("track link"), main artist(s)
 *   - genre (the catalogue), tags, description
 *   - visibility (public / private / scheduled)
 *   - the permissions switches (downloads, comments, RSS, embed, ...)
 *   - the advanced details (buy link, label, release date, ISRC, ...)
 *   - the preview clip
 *   - the licensing choice
 *
 * Validation rules are pulled from `config/media.php` so changing caps or
 * allowed MIMEs does not touch this class.
 */
#[Layout('layouts.app')]
#[Title('Upload')]
class Upload extends Component
{
    use WithFileUploads;

    /**
     * Temporary slots for the uploaded files. Livewire's WithFileUploads
     * trait stashes these in a temp directory and gives us an UploadedFile
     * handle that we can move into permanent storage via ->store().
     */
    public mixed $audio = null;

    public mixed $cover = null;

    public string $title = '';

    /**
     * The permalink part of the track's URL. Filled from the title
     * until the artist edits it by hand.
     */
    public string $slug = '';

    /**
     * "Main Artist(s)" -- comma separated.
     */
    public string $artists = '';

    /**
     * The id of the primary genre. Zero means "no genre" -- the
     * select uses a numeric value so the property never receives
     * an empty string (which a typed property cannot hold).
     */
    public int $genreId = 0;

    /**
     * Comma separated tags: mood, style, keywords.
     */
    public string $tags = '';

    public string $description = '';

    /**
     * The lyrics of the track.
     *
     * They are typed in the lyrics MODAL (the same one the track
     * page uses to show them), which hands the text back with the
     * Livewire event `lyrics-composed` -- see `applyLyrics()`.
     */
    public string $lyrics = '';

    /**
     * "public", "private" or "scheduled".
     */
    public string $visibility = 'public';

    /**
     * When a scheduled track goes live (Y-m-d\TH:i).
     */
    public string $scheduledReleaseAt = '';

    // -- Advanced details -------------------------------------------------

    public string $purchaseUrl = '';

    public string $labelName = '';

    public string $releaseTitle = '';

    public string $releaseDate = '';

    public string $publisher = '';

    public string $composer = '';

    public string $isrc = '';

    public string $pLine = '';

    public bool $containsMusic = true;

    public bool $isExplicit = false;

    /**
     * The licensing choice (see App\Enums\TrackLicense).
     */
    public string $license = 'all-rights-reserved';

    // -- Permissions ------------------------------------------------------

    public bool $isDownloadable = false;

    public bool $offlineListening = true;

    public bool $feedable = true;

    public bool $embeddable = true;

    public bool $apiStreamable = true;

    public bool $commentable = true;

    public bool $revealComments = true;

    public bool $revealStats = true;

    // -- The preview clip -------------------------------------------------

    /**
     * The clip window, as "M:SS" strings.
     */
    public string $clipStart = '0:00';

    public string $clipEnd = '0:20';

    /**
     * Keep the permalink in sync with the title until the artist
     * edits it by hand. Once they touch it, the field belongs to
     * them.
     */
    public bool $slugIsCustom = false;

    /**
     * The title the current slug was generated from. Locked: it is
     * bookkeeping for the "the slug follows the title until the
     * artist edits it" rule, never user input.
     */
    #[Locked]
    public ?string $previousTitle = null;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $audioMaxKb = (int) ceil(((int) config('media.audio.max_bytes')) / 1024);
        $coverMaxKb = (int) ceil(((int) config('media.cover.max_bytes')) / 1024);

        // The genre is optional: the select uses 0 for "no genre",
        // so the `exists` rule only applies to a real id.
        $genreRules = ['nullable', 'integer', 'min:0'];
        if ($this->genreId > 0) {
            $genreRules[] = 'exists:genres,id';
        }

        return [
            'audio' => [
                'required',
                'file',
                'max:'.$audioMaxKb,
                new SupportedAudioMime,
            ],
            'cover' => [
                'nullable',
                'file',
                'max:'.$coverMaxKb,
                new SupportedImageMime,
            ],
            'title' => ['required', 'string', 'min:1', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120', 'alpha_dash'],
            'artists' => ['nullable', 'string', 'max:255', new NoSelfReference],
            'genreId' => $genreRules,
            'tags' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'lyrics' => ['nullable', 'string', 'max:20000'],
            'visibility' => ['required', 'string', 'in:public,private,scheduled'],
            'scheduledReleaseAt' => [
                'nullable',
                'required_if:visibility,scheduled',
                'date_format:Y-m-d\TH:i',
            ],
            'purchaseUrl' => ['nullable', 'string', 'url', 'max:2048'],
            'labelName' => ['nullable', 'string', 'max:255'],
            'releaseTitle' => ['nullable', 'string', 'max:255'],
            'releaseDate' => ['nullable', 'date_format:Y-m-d'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'composer' => ['nullable', 'string', 'max:255'],
            'isrc' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z]{2}[A-Z0-9]{3}\d{7}$/'],
            'pLine' => ['nullable', 'string', 'max:255'],
            'containsMusic' => ['boolean'],
            'isExplicit' => ['boolean'],
            'license' => ['required', 'string', Rule::in(array_column(TrackLicense::cases(), 'value'))],
            'isDownloadable' => ['boolean'],
            'offlineListening' => ['boolean'],
            'feedable' => ['boolean'],
            'embeddable' => ['boolean'],
            'apiStreamable' => ['boolean'],
            'commentable' => ['boolean'],
            'revealComments' => ['boolean'],
            'revealStats' => ['boolean'],
            'clipStart' => ['nullable', 'string', 'max:10'],
            'clipEnd' => ['nullable', 'string', 'max:10'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'audio' => 'audio file',
            'cover' => 'cover image',
            'isPublic' => 'visibility',
            'visibility' => 'visibility',
            'genreId' => 'genre',
            'artists' => 'main artist',
            'slug' => 'track link',
            'isrc' => 'ISRC',
            'pLine' => 'P line',
            'purchaseUrl' => 'buy link',
            'labelName' => 'record label',
            'releaseTitle' => 'release title',
            'releaseDate' => 'release date',
            'clipStart' => 'clip start',
            'clipEnd' => 'clip end',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationMessages(): array
    {
        return [
            'slug.alpha_dash' => __('The track link may only contain letters, numbers, dashes and underscores.'),
            'purchaseUrl.url' => __('The buy link must be a valid URL (including https://).'),
            'isrc.regex' => __('An ISRC is 12 characters: two letters, three letters or digits, then seven digits (for example USUM15900001).'),
            'scheduledReleaseAt.required_if' => __('Pick the date and time the track should go live.'),
            'scheduledReleaseAt.date_format' => __('The release date and time are not valid.'),
            'genreId.exists' => __('Pick a genre from the list.'),
        ];
    }

    /**
     * Take the lyrics the lyrics modal composed.
     *
     * The modal is a different Livewire component (it is mounted
     * in the layout), so it hands the text back with a Livewire
     * event. A Livewire event is the right tool for this leg:
     * it is dispatched by one component and received by another
     * one on the same page.
     */
    #[On('lyrics-composed')]
    public function applyLyrics(string $lyrics): void
    {
        $this->lyrics = $lyrics;
    }

    /**
     * The permalink follows the title until the artist edits it.
     *
     * The slug is regenerated only while it still matches the slug
     * of the PREVIOUS title -- once the artist has typed a slug of
     * their own it no longer matches, and the field belongs to
     * them.
     */
    public function updatedTitle(): void
    {
        $this->syncSlugFromTitle();
    }

    /**
     * Fill the title (and the track link that follows it) from the
     * name of the picked file -- BEFORE the file has travelled to
     * the server.
     *
     * The browser calls this the moment the artist picks the file,
     * so the form shows a title (and a permalink) right away
     * instead of after the upload. The rule lives on the SERVER:
     * the title is only filled while it is EMPTY, so a title the
     * artist typed is never overwritten -- and because the check
     * happens here, the race between this call and the upload's own
     * request cannot clobber anything (whichever lands last, the
     * server sees the title it already has).
     */
    public function prefillTitleFromFileName(string $fileName): void
    {
        if ($this->title !== '') {
            return;
        }

        $title = $this->titleFromFilename($fileName);

        if ($title === '') {
            return;
        }

        $this->title = $title;

        $this->syncSlugFromTitle();
    }

    /**
     * The filename pre-fills the title -- and the permalink follows.
     *
     * SoundCloud convention: picking "Midnight_Drive (master).mp3"
     * fills the title with "Midnight Drive (master)" (underscores
     * become spaces, the extension is dropped) so the artist does not
     * retype the name, and the track link follows the new title. The
     * title is only filled while it is EMPTY -- a title the artist has
     * already typed is theirs, and replacing or removing the file
     * never clobbers it.
     *
     * The TAGS of the file have the last word: a file that carries an
     * ID3 title ("Midnight Drive") gives a better title than its file
     * name does, so the tag wins -- but only while the title still
     * holds the name the file gave (the browser fills it the moment
     * the file is picked, so "the artist did not touch it" is the
     * same state as "the title is the file name").
     */
    public function updatedAudio(): void
    {
        if (! $this->audio instanceof TemporaryUploadedFile) {
            return;
        }

        $fromFileName = $this->titleFromFilename($this->audio->getClientOriginalName());

        $metadata = AudioMetadata::read($this->audio->getRealPath());

        $titleIsUntouched = $this->title === '' || $this->title === $fromFileName;

        if ($titleIsUntouched) {
            $tagTitle = $metadata !== null ? $metadata->title : null;

            $this->title = $tagTitle !== null ? $tagTitle : $fromFileName;
        }

        if ($this->artists === '' && $metadata !== null && $metadata->artist !== null) {
            $this->artists = $metadata->artist;
        }

        if ($this->description === '' && $metadata !== null && $metadata->comment !== null) {
            $this->description = mb_substr($metadata->comment, 0, 5000);
        }

        if ($this->genreId === 0 && $metadata !== null && $metadata->genre !== null) {
            $genre = Genre::query()->whereRaw('lower(name) = ?', [mb_strtolower($metadata->genre)])->first();
            $this->genreId = $genre !== null ? $genre->id : 0;
        }

        // The EMBEDDED cover of the file becomes the track's cover
        // -- unless the artist picked one of their own.
        if ($this->cover === null) {
            $this->cover = $this->coverFromMetadata($metadata);
        }

        $this->syncSlugFromTitle();
    }

    /**
     * The embedded artwork of the audio file as a cover the form
     * can show and the save can store.
     *
     * The bytes are written into Livewire's TEMPORARY upload
     * directory and handed back as a `TemporaryUploadedFile` -- the
     * very same kind of handle an uploaded cover is. Everything
     * downstream (the preview, the validation, the storage) works
     * unchanged.
     */
    private function coverFromMetadata(?AudioMetadata $metadata): ?TemporaryUploadedFile
    {
        if ($metadata === null || $metadata->artworkBytes === null) {
            return null;
        }

        $allowedMimes = (array) config('media.cover.mimes', ['image/jpeg', 'image/png']);
        $mime = $metadata->artworkMime;

        if ($mime === null || ! in_array($mime, $allowedMimes, true)) {
            return null;
        }

        // The cover cap: an oversized artwork is dropped rather
        // than failing the whole upload at the validation step.
        $maxBytes = (int) config('media.cover.max_bytes');
        if ($maxBytes > 0 && strlen($metadata->artworkBytes) > $maxBytes) {
            return null;
        }

        $disk = FileUploadConfiguration::disk();
        $extension = $mime === 'image/png' ? 'png' : 'jpg';
        $name = 'embedded-cover-'.Str::random(24).'.'.$extension;

        FileUploadConfiguration::storage()->put(
            FileUploadConfiguration::path($name),
            $metadata->artworkBytes,
        );

        return new TemporaryUploadedFile($name, $disk);
    }

    /**
     * The slug is regenerated only while it still matches the slug
     * of the PREVIOUS title -- once the artist has typed a slug of
     * their own it no longer matches, and the field belongs to
     * them. Shared by the title updates and the filename pre-fill.
     */
    private function syncSlugFromTitle(): void
    {
        $previousSlug = Str::slug((string) $this->previousTitle);

        if ($this->slug === '' || $this->slug === $previousSlug) {
            $this->slug = Str::slug($this->title);
        }

        $this->previousTitle = $this->title;
    }

    /**
     * The file name as a track title: the extension is dropped,
     * underscores read as word separators, runs of whitespace
     * collapse to one space, and the result is capped at the
     * column's length so the save-time validation cannot fail on it.
     */
    private function titleFromFilename(string $filename): string
    {
        $title = str_replace('_', ' ', pathinfo($filename, PATHINFO_FILENAME));
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));

        return mb_substr($title, 0, 255);
    }

    public function mount(): void
    {
        $this->previousTitle = $this->title;
    }

    /**
     * A "public" track with a release date in the future is a
     * scheduled track: it stays private until the moment arrives.
     */
    public function updatedVisibility(): void
    {
        if ($this->visibility !== 'scheduled') {
            $this->scheduledReleaseAt = '';
        }
    }

    public function save(): mixed
    {
        $validated = $this->validate();

        // The track link is either still FOLLOWING the title (it was
        // never edited by hand -- it equals the slug of the previous
        // title, or it is empty) or it is the artist's own. A following
        // slug that collides with an existing track is uniquified like
        // a generated one ("test" becomes "test-1") -- the artist only
        // typed a title, so a hard error would be rude. A HAND-TYPED
        // slug that collides is an error: the link is theirs, and it
        // must never be silently rewritten to "test-1". Without either
        // check the insert dies on the `tracks.slug` unique constraint
        // (the model's creating hook only generates when the slug is
        // empty).
        $slugIsFollowing = $validated['slug'] === ''
            || $validated['slug'] === Str::slug((string) $this->previousTitle);

        if ($slugIsFollowing) {
            $validated['slug'] = Track::generateUniqueTrackSlug($this->title);
            // The row below (and the redirect) read the property, so
            // the uniquified value has to land there too -- the form
            // then shows the link the track actually got.
            $this->slug = $validated['slug'];
        } elseif (Track::where('slug', $validated['slug'])->exists()) {
            throw ValidationException::withMessages([
                'slug' => __('This track link is already in use. Pick another one.'),
            ]);
        }

        // Rate limit: 10 uploads an hour per user. Uploads are the
        // most expensive thing a user can trigger (a 50 MB write
        // plus an ffmpeg run), so they get the tightest budget.
        Throttle::hit('uploads:'.(int) Auth::id(), 10, 3600);

        // The account may only hold so much audio (three hours by
        // default -- see `App\Support\StorageQuota`). The check runs
        // BEFORE the file is written, so a refused upload does not
        // leave anything on the disk.
        $this->guardStorageQuota();

        // The audio goes on the PRIVATE `tracks` disk, under its OWN
        // stream key: `audio/<key>/audio.<ext>`. The key is minted HERE
        // (before the file is written, before the row exists) so the
        // path is deterministic -- the nginx `secure_link` location
        // maps `/audiofile/<key>/audio.<ext>` straight onto that file
        // and php-fpm is out of the delivery path entirely. The
        // Track's `saving` hook keeps an explicitly set key (it only
        // fills an empty one), and the row below carries it.
        // `storeAs` (not `store`) names the file ourselves; a random
        // name would defeat the point of the directory.
        $streamKey = bin2hex(random_bytes(20));
        $audioPath = $this->audio->storeAs(
            'audio/'.$streamKey,
            'audio.'.$this->uploadExtension(),
            'tracks',
        );
        // `store()` returns a path even in pathological cases (disk
        // full, read-only filesystem, transient I/O error). Without
        // this verification, the DB row would point to nothing and
        // the track would be broken from the moment it's created.
        $this->verifyFilePersisted(
            $audioPath,
            (int) $this->audio->getSize(),
            'audio file',
            'tracks',
        );

        $coverPath = null;
        $coverThumbPath = null;
        $coverLargePath = null;
        if ($this->cover !== null) {
            $coverPath = $this->cover->store('covers', 'public');
            $this->verifyFilePersisted(
                $coverPath,
                (int) $this->cover->getSize(),
                'cover image',
                'public',
            );
            // The feed-size thumbnail for the card artwork and the
            // large variant for the cover lightbox. A failure here
            // is logged by `CoverThumbs` and stores null -- the
            // cards fall back to the full cover.
            $coverThumbPath = CoverThumbs::generate($coverPath);
            $coverLargePath = CoverThumbs::generateLarge($coverPath);
        }

        $tags = $this->normaliseTags($this->tags);
        $artists = $this->normaliseTags($this->artists);

        $scheduledReleaseAt = $this->scheduledReleaseAt !== ''
            ? Carbon::createFromFormat('Y-m-d\TH:i', $this->scheduledReleaseAt)
            : null;

        // A scheduled track is stored as PRIVATE: it flips to public
        // when its release time arrives (see the
        // `tracks:publish-scheduled` command). Storing it as public
        // would leak it through every `where('is_public', true)`
        // query in the app.
        $isPublic = $this->visibility === 'public'
            && ! ($scheduledReleaseAt !== null && $scheduledReleaseAt->isFuture());

        [$clipStartMs, $clipEndMs] = $this->clipRange();

        // The track belongs to the ACTIVE persona (the identity
        // the public sees); the internal `uploaded_by` column
        // remembers the ACCOUNT for the contributor permissions
        // and the storage quota.
        $track = Track::create([
            'persona_id' => ActingPersona::require(
                'audio',
                __('You need a persona to upload a track.'),
            )->id,
            'uploaded_by' => Auth::id(),
            'title' => $this->title,
            'slug' => $this->slug !== '' ? $this->slug : null,
            'description' => $this->description !== '' ? $this->description : null,
            // Empty lyrics are stored as NULL, so "no lyrics" is
            // one state and not two.
            'lyrics' => trim($this->lyrics) !== '' ? $this->lyrics : null,
            // The stream address (and the storage directory) minted
            // above.
            'stream_key' => $streamKey,
            'audio_path' => $audioPath,
            'mime_type' => $this->audio->getMimeType(),
            'size_bytes' => $this->audio->getSize(),
            'cover_image_path' => $coverPath,
            'cover_thumb_path' => $coverThumbPath,
            'cover_large_path' => $coverLargePath,
            'is_public' => $isPublic,
            'tags' => $tags,
            'artists' => $artists !== [] ? $artists : null,
            'primary_genre_id' => $this->genreId > 0 ? $this->genreId : null,
            'purchase_url' => $this->purchaseUrl !== '' ? $this->purchaseUrl : null,
            'label_name' => $this->labelName !== '' ? $this->labelName : null,
            'release_title' => $this->releaseTitle !== '' ? $this->releaseTitle : null,
            'release_date' => $this->releaseDate !== '' ? $this->releaseDate : null,
            'publisher' => $this->publisher !== '' ? $this->publisher : null,
            'composer' => $this->composer !== '' ? $this->composer : null,
            'isrc' => $this->isrc !== '' ? strtoupper($this->isrc) : null,
            'p_line' => $this->pLine !== '' ? $this->pLine : null,
            'contains_music' => $this->containsMusic,
            'is_explicit' => $this->isExplicit,
            'license' => $this->license,
            'scheduled_release_at' => $scheduledReleaseAt,
            'is_downloadable' => $this->isDownloadable,
            'offline_listening' => $this->offlineListening,
            'feedable' => $this->feedable,
            'embeddable' => $this->embeddable,
            'api_streamable' => $this->apiStreamable,
            'commentable' => $this->commentable,
            'reveal_comments' => $this->revealComments,
            'reveal_stats' => $this->revealStats,
            'clip_start_ms' => $clipStartMs,
            'clip_end_ms' => $clipEndMs,
        ]);

        // The extra genres of the track (beyond the primary one)
        // are attached through the pivot. The form only asks for
        // one genre, so this is normally empty -- but the pivot
        // makes the "more like this" queries possible later.
        if ($this->genreId > 0) {
            $track->genres()->syncWithoutDetaching([$this->genreId]);
        }

        // Extract the dominant / light / dark
        // colors from the cover image and save
        // them to the track row. The track page
        // hero gradient and the WaveSurfer
        // waveform's waveColor / progressColor
        // both read these columns directly
        // (server-rendered), so the gradient
        // appears immediately on first paint.
        //
        // This is a sync call -- the upload
        // component's user has already waited
        // for the file write + verify, and a
        // ~50-200 ms color extraction is in the
        // same order of magnitude. The extraction
        // is best-effort (failure is logged and
        // the track row is left with null color
        // columns, which the Blade view's :style
        // binding handles by falling through
        // to the empty string).
        $track->extractAndSaveCoverColors();

        ProcessTrackAudio::dispatch($track->id);

        // NAVIGATE the soft way: a plain `redirect()->route()` from a
        // Livewire action sends the browser through a FULL page load,
        // and a full load destroys the page -- the global player
        // (persisted across navigations with @persist('player')) stops
        // playing mid-track. `$this->redirectRoute(..., navigate: true)`
        // takes the wire:navigate path instead, which carries the
        // player's DOM over to the track page and keeps the audio
        // running while the artist lands next to their new upload.
        $this->redirectRoute('tracks.show', [
            'persona' => $track->persona->slug,
            'track' => $track->slug,
        ], navigate: true);

        return null;
    }

    /**
     * The extension the uploaded audio is STORED under.
     *
     * The original client extension when it is a sane token
     * (letters/digits only), otherwise the one the server-detected
     * MIME maps to (`Track::extensionForMime`). The storage layout
     * needs the file to be NAMED (storeAs, not store), so "keep what
     * the artist's file was called" needs this check -- an odd or
     * crafted extension must not reach the disk.
     */
    private function uploadExtension(): string
    {
        $original = strtolower((string) $this->audio->getClientOriginalExtension());

        if (preg_match('/^[a-z0-9]{1,8}$/', $original) === 1) {
            return $original;
        }

        return Track::extensionForMime((string) $this->audio->getMimeType());
    }

    /**
     * Verify that a just-stored file actually exists on disk with the
     * expected size. `store()` returns a path, but the write can
     * silently fail in edge cases (quota, perms, SAPI-level rejection
     * that Livewire didn't surface). If the file is missing or has the
     * wrong size, we throw a clear error so the upload fails loudly
     * instead of creating a track row that points to nothing.
     *
     * Throwing here means `Track::create()` never runs, so the user
     * gets a visible error and the DB is left consistent.
     *
     * On a size mismatch we proactively delete the partial file so it
     * can't masquerade as a valid upload later.
     *
     * @throws RuntimeException
     */
    public function verifyFilePersisted(string $path, int $expectedSize, string $label, string $disk): void
    {
        $storage = Storage::disk($disk);

        if (! $storage->exists($path)) {
            throw new RuntimeException(sprintf(
                'The %s could not be saved to disk (expected at "%s"). '
                .'This is usually a disk permission or quota issue. '
                .'Please check storage/logs/laravel.log and try again.',
                $label,
                $path,
            ));
        }

        $actualSize = $storage->size($path);
        if ($actualSize !== $expectedSize) {
            $storage->delete($path);

            throw new RuntimeException(sprintf(
                'The %s saved to "%s" is %d bytes, but the upload was %d bytes. '
                .'The file is corrupt; the partial upload has been removed. Please try again.',
                $label,
                $path,
                (int) $actualSize,
                (int) $expectedSize,
            ));
        }
    }

    /**
     * Refuse the upload when the account has no room left for it.
     *
     * The limit is the account's audio allowance (three hours by
     * default, editable per account by an administrator). The
     * duration of the incoming file is measured with `ffprobe`, so
     * the check happens before anything is written to the disk.
     *
     * @throws ValidationException when the recording does not fit.
     */
    private function guardStorageQuota(): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        $path = $this->audio?->getRealPath();

        if (! is_string($path)) {
            return;
        }

        $reason = (new StorageQuota)->uploadBlockReason($user, $path);

        if ($reason === null) {
            return;
        }

        throw ValidationException::withMessages(['audio' => $reason]);
    }

    /**
     * Parse a comma-separated tag string into a deduplicated, trimmed array.
     *
     * @return array<int, string>
     */
    private function normaliseTags(string $raw): array
    {
        if ($raw === '') {
            return [];
        }

        $parts = array_map(
            static fn (string $tag): string => trim($tag),
            explode(',', $raw),
        );

        $parts = array_filter($parts, static fn (string $tag): bool => $tag !== '');

        return array_values(array_unique($parts));
    }

    /**
     * The preview clip as milliseconds.
     *
     * A malformed time falls back to the start of the track, so a
     * typo in the form cannot produce a broken clip.
     *
     * @return array{0: int, 1: int}
     */
    private function clipRange(): array
    {
        $start = $this->parseTime($this->clipStart);
        $end = $this->parseTime($this->clipEnd);

        if ($end <= $start) {
            $end = $start + 20_000;
        }

        return [$start, $end];
    }

    /**
     * Parse "M:SS" (or "MM:SS", or a plain number of seconds)
     * into milliseconds.
     */
    private function parseTime(string $value): int
    {
        $value = trim($value);

        if ($value === '') {
            return 0;
        }

        if (str_contains($value, ':')) {
            $parts = explode(':', $value);
            $minutes = (int) $parts[0];
            $seconds = (int) ($parts[1] ?? 0);

            return max(0, ($minutes * 60 + $seconds) * 1000);
        }

        return max(0, ((int) $value) * 1000);
    }

    /**
     * The genre catalogue for the select box.
     *
     * @return array<int, Genre>
     */
    #[Computed]
    public function genres(): array
    {
        return Genre::query()->orderBy('name')->get()->all();
    }

    public function render(): View
    {
        return view('livewire.tracks.upload', [
            'genres' => $this->genres(),
        ]);
    }

    /**
     * Livewire's default implementation translates any upload failure
     * (PHP rejected the file at the SAPI level, the temp upload
     * validator failed on MIME/size, etc.) into the unhelpful message
     * "The audio failed to upload." We override it to read the actual
     * validator output so the user sees something they can act on.
     */
    public function _uploadErrored(string $name, ?string $errorsInJson, bool $isMultiple): void
    {
        $this->dispatch('upload:errored', name: $name)->self();

        $messages = [];

        if (is_string($errorsInJson) && $errorsInJson !== '') {
            $decoded = json_decode($errorsInJson, true);
            if (is_array($decoded) && isset($decoded['errors']) && is_array($decoded['errors'])) {
                $messages = array_values(collect($decoded['errors'])
                    ->map(fn (array $bucket): string => $bucket[0] ?? '')
                    ->filter(static fn (string $msg): bool => $msg !== '')
                    ->all());
            }
        }

        $label = $name === 'audio' ? 'audio file' : ($name === 'cover' ? 'cover image' : $name);
        $attribute = __($label);

        // Decide which message to show. PHP itself rejects an
        // over-sized file at the SAPI level (no validator error),
        // Livewire's temp-upload validator rejects with a `max:`
        // kilobytes message, and anything else (mime, etc.) we
        // pass through verbatim.
        $message = $this->uploadErrorMessage($name, $attribute, $messages);

        throw ValidationException::withMessages([$name => $message]);
    }

    /**
     * Translate an upload failure into something the user can act on.
     *
     * @param  array<int, string>  $messages
     */
    private function uploadErrorMessage(string $name, string $attribute, array $messages): string
    {
        if ($messages === []) {
            // PHP dropped the file at the SAPI level — almost always
            // upload_max_filesize or post_max_size. We have no
            // validator message to show, so we tell the user what to
            // check.
            return sprintf(
                'The %s could not be uploaded. This is usually caused by PHP\'s upload_max_filesize or post_max_size being too low in php.ini.',
                $attribute,
            );
        }

        $joined = strtolower(implode(' ', $messages));

        if (str_contains($joined, 'kilobytes') || str_contains($joined, ' kb')) {
            return sprintf(
                'The %s is too large for the server\'s temporary upload limit. Check php.ini for upload_max_filesize and post_max_size, or lower the cap in config/media.php.',
                $attribute,
            );
        }

        return $messages[0] ?? sprintf('The %s failed to upload.', $attribute);
    }
}
