<?php

declare(strict_types=1);

namespace App\Actions\Personas;

use App\Enums\PersonaRole;
use App\Enums\PersonaType;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\PersonaOwnershipHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create a persona and make an account its owner.
 *
 * This is the ONLY place a persona comes into existence:
 *
 *  - registration (`CreateNewUser`) gives every new account its
 *    default persona (the allowance always covers it: the limit
 *    counts the personas on TOP of that one, and an unlimited
 *    account is unlimited);
 *  - the persona management page adds the further ones;
 *  - tests use it through the `PersonaFactory`.
 *
 * Creating a persona is three writes that must happen together:
 * the persona row, the owner membership, and the first entry of
 * the ownership trail. A persona without an owner would be
 * unmanageable, so the three live in one transaction.
 */
class CreatePersona
{
    /**
     * @param  array{
     *     name: string,
     *     slug?: string|null,
     *     type?: PersonaType|string|null,
     *     bio?: string|null,
     *     location?: string|null,
     * }  $attributes
     */
    public function handle(User $owner, array $attributes, bool $makeDefault = false): Persona
    {
        // NOTE: the `manage-personas` permission is NOT checked
        // here. This action also creates the DEFAULT persona of a
        // new account (see `App\Actions\Fortify\CreateNewUser`),
        // and that account holds no permission yet. The permission
        // gates the "New persona" button of the personas index
        // (`App\Livewire\Personas\Index::save()`), which asks the
        // policy (`PersonaPolicy::create`).

        return DB::transaction(function () use ($owner, $attributes, $makeDefault): Persona {
            // The account's persona allowance. It is checked HERE
            // (and not only in the form) because this action is the
            // only place a persona comes into existence -- a
            // hand-crafted request must not slip past the limit.
            //
            // The check lives inside the transaction so the count
            // and the insert cannot drift apart.
            if (! $owner->canCreatePersona()) {
                throw ValidationException::withMessages([
                    'name' => __('You have reached the limit of :count personas.', [
                        'count' => $owner->personaLimit(),
                    ]),
                ]);
            }

            $type = $attributes['type'] ?? PersonaType::Artist;

            // A fresh profile starts with the SHARED default banner
            // (the banner hero, not the empty stacked one) -- until
            // its owner uploads one of their own. The file is
            // shared, so `UpdatePersona` protects it from deletion
            // when a persona replaces or removes its banner.
            $persona = Persona::create([
                'name' => $attributes['name'],
                'slug' => $attributes['slug'] ?? null,
                'type' => $type instanceof PersonaType ? $type->value : $type,
                'bio' => $attributes['bio'] ?? null,
                'location' => $attributes['location'] ?? null,
                'banner_path' => Persona::DEFAULT_BANNER_PATH,
                'created_by' => $owner->id,
            ]);

            PersonaMember::create([
                'persona_id' => $persona->id,
                'user_id' => $owner->id,
                'role' => PersonaRole::Owner,
                'status' => PersonaMember::STATUS_ACTIVE,
                'joined_at' => now(),
            ]);

            PersonaOwnershipHistory::create([
                'persona_id' => $persona->id,
                'previous_owner_id' => null,
                'new_owner_id' => $owner->id,
                'transferred_at' => now(),
            ]);

            if ($makeDefault || $owner->default_persona_id === null) {
                $owner->forceFill(['default_persona_id' => $persona->id])->save();
            }

            return $persona;
        });
    }
}
