<?php

declare(strict_types=1);

namespace App\Livewire\Personas;

use App\Actions\Personas\CreatePersona;
use App\Enums\PersonaRole;
use App\Enums\PersonaType;
use App\Livewire\Actions\UpdatePersona;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Rules\SupportedImageMime;
use App\Support\ActingPersona;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The account's persona list -- the private production surface.
 *
 * This page is the account's own workshop: every persona the
 * account manages, with a create form, an activation switch and
 * a link into each persona's management page. It is only
 * reachable when signed in and nothing about it is public --
 * nobody can discover which accounts stand behind a persona
 * from the outside.
 */
/**
 * PHPStan: `$this->personas` is a computed property (`getPersonasProperty()`);
 * PHPStan cannot see Livewire's accessor convention.
 *
 * @property-read Collection<int, array{persona: Persona, role: PersonaRole, roleLabel: string}> $personas
 */
#[Layout('layouts.app')]
#[Title('Personas')]
class Index extends Component
{
    use WithFileUploads;

    public bool $showCreateModal = false;

    public string $name = '';

    public string $slug = '';

    public string $type = 'artist';

    public string $bio = '';

    public mixed $avatar = null;

    public bool $makeActive = true;

    /**
     * The personas this account manages, with the viewer's role.
     *
     * @return Collection<int, array{persona: Persona, role: PersonaRole, roleLabel: string}>
     */
    public function getPersonasProperty(): Collection
    {
        $user = Auth::user();

        if ($user === null) {
            return new Collection;
        }

        return PersonaMember::query()
            ->where('user_id', $user->id)
            ->where('status', PersonaMember::STATUS_ACTIVE)
            ->with('persona')
            ->get()
            ->map(fn (PersonaMember $membership): array => [
                'persona' => $membership->persona,
                'role' => $membership->role,
                'roleLabel' => $membership->role->label(),
            ])
            ->sortBy(fn (array $row): string => mb_strtolower($row['persona']->name))
            ->values();
    }

    /**
     * Whether the account may create and edit personas.
     *
     * The permission is `manage-personas`, which the ARTIST role
     * holds. An account without it keeps the personas it has (they
     * may be older than the permission) but cannot create new ones
     * or edit them.
     */
    public function canManagePersonas(): bool
    {
        $user = Auth::user();

        // The rule lives in the policy (`PersonaPolicy::create`):
        // the `manage-personas` permission.
        return $user !== null && Gate::forUser($user)->allows('create', Persona::class);
    }

    /**
     * How many personas the account may own in total (0 = no
     * limit).
     */
    public function personaLimit(): int
    {
        $user = Auth::user();

        return $user === null ? 0 : $user->personaLimit();
    }

    /**
     * Whether the account may create another persona right now
     * (it holds the permission AND has room left).
     */
    public function canCreatePersona(): bool
    {
        $user = Auth::user();

        return $user !== null && $user->canCreatePersona();
    }

    /**
     * How many personas the account may still create.
     */
    public function personasRemaining(): int
    {
        $user = Auth::user();

        return $user === null ? 0 : $user->personasRemaining();
    }

    /**
     * How many personas the account owns right now.
     */
    public function ownedPersonasCount(): int
    {
        $user = Auth::user();

        return $user === null ? 0 : $user->ownedPersonasCount();
    }

    public function openCreateModal(): void
    {
        // Without the permission there is no create form at all --
        // and a hand-crafted call must not open one either.
        if (! $this->canManagePersonas() || ! $this->canCreatePersona()) {
            return;
        }

        $this->reset(['name', 'slug', 'type', 'bio', 'avatar', 'makeActive']);
        $this->type = 'artist';
        $this->makeActive = true;
        $this->resetErrorBag();
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
        $this->reset(['name', 'slug', 'type', 'bio', 'avatar', 'makeActive']);
        $this->resetErrorBag();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $avatarMaxKb = (int) ceil(((int) config('media.avatar.max_bytes')) / 1024);

        return [
            'name' => ['required', 'string', 'min:1', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120', 'alpha_dash'],
            'type' => ['required', 'string', 'in:'.implode(',', array_column(PersonaType::cases(), 'value'))],
            'bio' => ['nullable', 'string', 'max:2000'],
            'avatar' => ['nullable', 'file', 'max:'.$avatarMaxKb, new SupportedImageMime],
            'makeActive' => ['boolean'],
        ];
    }

    public function save(): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        // The permission is checked on the server: the button is
        // only a hint.
        if (! $this->canManagePersonas()) {
            throw new AuthorizationException(__('You are not allowed to manage personas.'));
        }

        // The allowance is checked here as well as in the action,
        // so the user gets the message before anything is
        // validated.
        if (! $user->canCreatePersona()) {
            throw ValidationException::withMessages([
                'name' => __('You have reached the limit of :count personas.', [
                    'count' => $user->personaLimit(),
                ]),
            ]);
        }

        $validated = $this->validate($this->rules());

        try {
            $persona = (new CreatePersona)->handle(
                $user,
                [
                    'name' => $validated['name'],
                    'slug' => $validated['slug'] ?? null,
                    'type' => $validated['type'],
                    'bio' => $validated['bio'] ?? null,
                ],
                // The DEFAULT persona is the one the account lands
                // on when it signs in. Only the first persona is
                // forced to be the default (the action does that
                // itself); afterwards the checkbox decides.
                false,
            );
        } catch (ValidationException $exception) {
            // Surface the action's errors on the matching fields,
            // then stop (the re-throw always throws, so `$persona`
            // below is only reached on success).
            $errors = [];

            foreach ($exception->errors() as $key => $messages) {
                $field = in_array($key, ['name', 'slug', 'type', 'bio'], true) ? $key : 'name';
                $errors[$field] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        // The avatar is stored by `UpdatePersona` so the
        // deterministic-path handling stays in one place.
        if (($validated['avatar'] ?? null) !== null) {
            (new UpdatePersona)->update($persona, [
                'avatar' => $validated['avatar'],
            ]);
        }

        // Activation: switching the session immediately was what
        // the checkbox promised.
        if ((bool) ($validated['makeActive'] ?? false)) {
            $user->setActivePersona($persona);

            // The header (the "acting as" banner and the account
            // menu) lives OUTSIDE this component, so it has to be
            // told that the identity changed -- otherwise it keeps
            // showing the previous persona until the next reload.
            $this->announcePersonaChange($persona);
        }

        $this->closeCreateModal();

        Flux::toast(
            variant: 'success',
            text: __('Persona ":name" has been created.', ['name' => $persona->name]),
        );
    }

    /**
     * The slug preview shown under the link field while typing.
     */
    public function slugPreview(): string
    {
        $slug = Str::slug($this->slug !== '' ? $this->slug : $this->name);

        return $slug !== '' ? '/p/'.$slug : '';
    }

    /**
     * Act as the given persona: store it as the session's active
     * identity. Only a persona the account manages can be
     * activated (`setActivePersona` checks the membership).
     */
    public function activate(int $personaId): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        $persona = Persona::query()->find($personaId);

        if ($persona === null) {
            return;
        }

        // The account may only act as a persona it manages -- the
        // id arrives from the browser, so this is the check that
        // matters (`PersonaPolicy::activate`).
        if (! Gate::forUser($user)->allows('activate', $persona)) {
            return;
        }

        $user->setActivePersona($persona);

        // The header lives outside this component: tell it that the
        // acting identity changed so the banner updates in place.
        $this->announcePersonaChange($persona);

        Flux::toast(
            variant: 'success',
            text: __('You are now acting as ":name".', ['name' => $persona->name]),
        );
    }

    /**
     * Tell the rest of the page that the acting persona changed.
     *
     * `App\Livewire\Personas\Banner` (the "acting as" strip in the
     * header) listens for this Livewire event and re-renders from
     * the session. The same name is ALSO a browser event, which is
     * what the account menu's "View :persona" entry listens for --
     * it is server-rendered markup inside a `<flux:menu>` that must
     * not be wrapped in a Livewire component (the menu aligns its
     * icons with a direct-child selector), so it updates itself
     * with Alpine instead.
     */
    protected function announcePersonaChange(Persona $persona): void
    {
        $this->dispatch(
            'persona-changed',
            name: $persona->name,
            slug: $persona->slug,
            url: route('persona.show', ['persona' => $persona->slug]),
        );
    }

    /**
     * Is this persona the one currently acting?
     */
    public function isActive(Persona $persona): bool
    {
        $acting = ActingPersona::current();

        return $acting !== null && (int) $acting->id === (int) $persona->id;
    }

    public function render(): View
    {
        /** @var view-string $view */
        $view = 'livewire.personas.index';

        // Livewire v4 does NOT expose computed properties as bare
        // view variables, so the collection is passed explicitly.
        $acting = ActingPersona::current();
        $user = Auth::user();

        return view($view, [
            'personas' => $this->personas,
            'activePersonaId' => $acting !== null ? (int) $acting->id : 0,
            'canManagePersonas' => $this->canManagePersonas(),
            'canCreatePersona' => $user !== null && $user->canCreatePersona(),
            'personaLimit' => $this->personaLimit(),
            'personasRemaining' => $this->personasRemaining(),
            'ownedPersonasCount' => $this->ownedPersonasCount(),
        ]);
    }
}
