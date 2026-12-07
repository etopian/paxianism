<?php

declare(strict_types=1);

namespace App\Livewire\Personas;

use App\Actions\Personas\CreatePersonaInvitation;
use App\Actions\Personas\DeletePersona;
use App\Actions\Personas\RemovePersonaMember;
use App\Actions\Personas\RevokePersonaInvitation;
use App\Actions\Personas\SetPersonaMemberRole;
use App\Actions\Personas\TransferPersonaOwnership;
use App\Enums\PersonaRole;
use App\Enums\PersonaType;
use App\Livewire\Actions\UpdatePersona;
use App\Models\Persona;
use App\Models\PersonaInvitation;
use App\Models\PersonaMember;
use App\Models\PersonaOwnershipHistory;
use App\Models\User;
use App\Rules\SupportedImageMime;
use App\Support\ProfileSections;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The management page of ONE persona: the public profile fields,
 * the team (roles, invitations, removal), the ownership transfer
 * and its history, and the persona's deletion.
 *
 * Everything here is account-only: the URL is not linked from any
 * public page and the component refuses viewers who do not manage
 * the persona (404, like a team page -- the existence of the
 * management surface is not public knowledge either).
 *
 * PHPStan: `$this->members` / `$this->invitations` / `$this->ownershipTrail`
 * are computed properties (`get...Property()`); PHPStan cannot see
 * Livewire's accessor convention.
 *
 * @property-read Collection<int, PersonaMember> $members
 * @property-read Collection<int, PersonaInvitation> $invitations
 * @property-read Collection<int, PersonaOwnershipHistory> $ownershipTrail
 */
#[Layout('layouts.app')]
#[Title('Manage persona')]
class Manage extends Component
{
    use WithFileUploads;

    #[Locked]
    public Persona $persona;

    // -----------------------------------------------------------------
    // Public profile fields
    // -----------------------------------------------------------------

    public string $name = '';

    public string $slug = '';

    public string $type = 'artist';

    public string $bio = '';

    public string $location = '';

    public mixed $avatar = null;

    public mixed $banner = null;

    public bool $removeBanner = false;

    // -----------------------------------------------------------------
    // Team: invitations
    // -----------------------------------------------------------------

    public string $inviteEmail = '';

    public string $inviteRole = 'editor';

    // -----------------------------------------------------------------
    // Team: role editing / ownership transfer / delete
    // -----------------------------------------------------------------

    /** @var array<int, int> */
    public array $memberRoles = [];

    public string $transferToEmail = '';

    public bool $confirmDelete = false;

    public function mount(Persona $persona): void
    {
        $user = Auth::user();

        // Not a manager? The page does not exist for you -- 404
        // instead of 403, so even the EXISTENCE of the management
        // surface stays hidden. The rule lives in the policy
        // (`PersonaPolicy::activate` -- the same "may this account
        // act for this persona" question).
        if ($user === null || ! Gate::forUser($user)->allows('activate', $persona)) {
            abort(404);
        }

        $this->persona = $persona;
        $this->fillProfileForm();
        $this->fillSectionsForm();
    }

    public function fillProfileForm(): void
    {
        $this->name = $this->persona->name;
        $this->slug = $this->persona->slug;
        $this->type = $this->persona->type->value;
        $this->bio = (string) $this->persona->bio;
        $this->location = (string) $this->persona->location;
        $this->avatar = null;
        $this->banner = null;
        $this->removeBanner = false;
    }

    // -----------------------------------------------------------------
    // Permission helpers
    // -----------------------------------------------------------------

    /**
     * Whether the signed-in account may EDIT the persona's public
     * profile.
     *
     * Two things have to line up: the account's ROLE on the persona
     * (owner / admin / editor) and the `manage-personas`
     * PERMISSION. An account that manages a persona but does not
     * hold the permission keeps the persona -- it may still hand it
     * over or delete it -- but it cannot edit the public identity.
     */
    public function canEditProfile(): bool
    {
        $user = Auth::user();

        // The rule lives in the policy (`PersonaPolicy::update`):
        // the role on the persona (owner / admin / editor) AND the
        // `manage-personas` permission.
        return $user !== null && Gate::forUser($user)->allows('update', $this->persona);
    }

    public function canManageTeam(): bool
    {
        $user = Auth::user();

        // `PersonaPolicy::manageTeam` -- the owner / admin roles.
        return $user !== null && Gate::forUser($user)->allows('manageTeam', $this->persona);
    }

    public function isOwner(): bool
    {
        $user = Auth::user();

        // `PersonaPolicy::delete` -- only the owner may delete the
        // persona, so it is the same question.
        return $user !== null && Gate::forUser($user)->allows('delete', $this->persona);
    }

    // -----------------------------------------------------------------
    // Save the public profile
    // -----------------------------------------------------------------

    /**
     * @return array<string, array<int, mixed>>
     */
    public function profileRules(): array
    {
        $avatarMaxKb = (int) ceil(((int) config('media.avatar.max_bytes')) / 1024);
        $bannerMaxKb = (int) ceil(((int) config('media.banner.max_bytes')) / 1024);

        return [
            'name' => ['required', 'string', 'min:1', 'max:255'],
            'slug' => ['required', 'string', 'min:1', 'max:120', 'alpha_dash'],
            'type' => ['required', 'string', 'in:'.implode(',', array_column(PersonaType::cases(), 'value'))],
            'bio' => ['nullable', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:120'],
            'avatar' => ['nullable', 'file', 'max:'.$avatarMaxKb, new SupportedImageMime],
            'banner' => ['nullable', 'file', 'max:'.$bannerMaxKb, new SupportedImageMime],
            'removeBanner' => ['boolean'],
        ];
    }

    public function saveProfile(): void
    {
        if (! $this->canEditProfile()) {
            return;
        }

        $validated = $this->validate($this->profileRules());

        try {
            (new UpdatePersona)->update($this->persona, [
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'type' => $validated['type'],
                'bio' => $validated['bio'] ?? null,
                'location' => $validated['location'] ?? null,
                'avatar' => $validated['avatar'] ?? null,
                'banner' => $validated['banner'] ?? null,
                'removeBanner' => (bool) ($validated['removeBanner'] ?? false),
            ]);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $field = in_array($key, ['name', 'slug', 'type', 'bio', 'location', 'avatar', 'banner'], true)
                    ? $key
                    : 'slug';
                throw ValidationException::withMessages([$field => $messages]);
            }
        }

        $this->fillProfileForm();

        Flux::toast(variant: 'success', text: __('The public profile has been saved.'));
    }

    // -----------------------------------------------------------------
    // Profile sections (the tabs of the public profile)
    // -----------------------------------------------------------------

    /**
     * The sections the persona switched OFF.
     *
     * A public property, so it is untrusted input: `saveSections()`
     * only accepts the slugs the app knows about.
     *
     * @var array<int, string>
     */
    public array $hiddenSections = [];

    /**
     * Fill the sections form with the persona's current state.
     */
    public function fillSectionsForm(): void
    {
        $this->hiddenSections = $this->persona->hiddenSectionSlugs();
    }

    /**
     * Save the sections the persona switched off.
     */
    public function saveSections(): void
    {
        if (! $this->canEditProfile()) {
            return;
        }

        $validated = $this->validate([
            'hiddenSections' => ['array'],
            'hiddenSections.*' => ['string', 'in:'.implode(',', ProfileSections::slugs())],
        ], [
            'hiddenSections.*.in' => __('Unknown profile section.'),
        ]);

        $hidden = array_values(array_unique($validated['hiddenSections']));

        $this->persona->forceFill(['hidden_sections' => $hidden])->save();
        $this->persona->refresh();

        $this->fillSectionsForm();

        Flux::toast(variant: 'success', text: __('The profile sections have been saved.'));
    }

    // -----------------------------------------------------------------
    // Team: list
    // -----------------------------------------------------------------

    /**
     * The active members with their users.
     *
     * @return Collection<int, PersonaMember>
     */
    public function getMembersProperty(): Collection
    {
        return PersonaMember::query()
            ->where('persona_id', $this->persona->id)
            ->where('status', PersonaMember::STATUS_ACTIVE)
            ->with('user:id,name,username,email')
            ->orderBy('joined_at')
            ->get();
    }

    /**
     * The open invitations.
     *
     * @return Collection<int, PersonaInvitation>
     */
    public function getInvitationsProperty(): Collection
    {
        return $this->persona->invitations()
            ->where('status', PersonaInvitation::STATUS_PENDING)
            ->get();
    }

    /**
     * The ownership trail, oldest first.
     *
     * @return Collection<int, PersonaOwnershipHistory>
     */
    public function getOwnershipTrailProperty(): Collection
    {
        return $this->persona->ownershipHistory()->with(['previousOwner', 'newOwner'])->orderBy('transferred_at')->get();
    }

    // -----------------------------------------------------------------
    // Team: invite
    // -----------------------------------------------------------------

    /**
     * @return array<string, array<int, mixed>>
     */
    public function inviteRules(): array
    {
        return [
            'inviteEmail' => ['required', 'string', 'email', 'max:255'],
            'inviteRole' => ['required', 'string', 'in:'.implode(',', array_map(
                fn (PersonaRole $role): string => $role->value,
                PersonaRole::invitable(),
            ))],
        ];
    }

    public function invite(): void
    {
        if (! $this->canManageTeam()) {
            return;
        }

        $validated = $this->validate($this->inviteRules());

        try {
            $invitation = (new CreatePersonaInvitation)->handle(
                $this->persona,
                Auth::user(),
                $validated['inviteEmail'],
                PersonaRole::from($validated['inviteRole']),
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'inviteEmail' => $exception->validator->errors()->first(),
            ]);
        }

        $this->reset('inviteEmail', 'inviteRole');

        Flux::toast(
            variant: 'success',
            text: __('An invitation has been sent to :email.', ['email' => (string) $invitation->invited_email]),
        );
    }

    public function revokeInvitation(int $invitationId): void
    {
        if (! $this->canManageTeam()) {
            return;
        }

        (new RevokePersonaInvitation)->handle($this->persona, $invitationId);
    }

    // -----------------------------------------------------------------
    // Team: roles + removal
    // -----------------------------------------------------------------

    public function changeRole(int $memberId, string $role): void
    {
        if (! $this->canManageTeam()) {
            return;
        }

        try {
            (new SetPersonaMemberRole)->handle(
                $this->persona,
                Auth::user(),
                $memberId,
                PersonaRole::from($role),
            );
        } catch (ValidationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->validator->errors()->first());
        }
    }

    public function removeMember(int $memberId): void
    {
        if (! $this->canManageTeam()) {
            return;
        }

        try {
            (new RemovePersonaMember)->handle($this->persona, Auth::user(), $memberId);
        } catch (ValidationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->validator->errors()->first());
        }
    }

    // -----------------------------------------------------------------
    // Ownership transfer
    // -----------------------------------------------------------------

    public function transferOwnership(): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $validated = $this->validate(['transferToEmail' => ['required', 'email']]);

        $nextOwner = User::query()->where('email', $validated['transferToEmail'])->first();

        if ($nextOwner === null) {
            throw ValidationException::withMessages([
                'transferToEmail' => __('No account uses that email address.'),
            ]);
        }

        try {
            (new TransferPersonaOwnership)->handle($this->persona, Auth::user(), $nextOwner);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'transferToEmail' => $exception->validator->errors()->first(),
            ]);
        }

        $this->reset('transferToEmail');

        Flux::toast(
            variant: 'success',
            text: __(':name now owns ":persona".', ['name' => $nextOwner->name, 'persona' => $this->persona->name]),
        );
    }

    // -----------------------------------------------------------------
    // Delete
    // -----------------------------------------------------------------

    public function deletePersona(): void
    {
        if (! $this->isOwner()) {
            return;
        }

        (new DeletePersona)->handle($this->persona, Auth::user());

        Flux::toast(variant: 'success', text: __('The persona has been deleted.'));

        $this->redirect(route('personas.index'), navigate: true);
    }

    public function render(): View
    {
        /** @var view-string $view */
        $view = 'livewire.personas.manage';

        // Livewire v4 does NOT expose computed properties as bare
        // view variables, so the collections are passed explicitly.
        return view($view, [
            'members' => $this->members,
            'invitations' => $this->invitations,
            'ownershipTrail' => $this->ownershipTrail,
        ]);
    }
}
