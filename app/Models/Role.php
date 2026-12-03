<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;
use Laratrust\Models\Role as RoleModel;

/**
 * A Laratrust role.
 *
 * The rows are seeded by `Database\Seeders\LaratrustSeeder` (one
 * per `App\Enums\UserRole` case) and linked to users through the
 * `role_user` pivot.
 *
 * @property int $id
 * @property string $name
 * @property string|null $display_name
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Permission> $permissions
 * @property-read Collection<int, User> $users
 */
#[Fillable(['name', 'display_name', 'description'])]
class Role extends RoleModel
{
    /**
     * The permissions attached to this role.
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            Permission::class,
            config('laratrust.tables.permission_role'),
            config('laratrust.foreign_keys.role'),
            config('laratrust.foreign_keys.permission'),
        );
    }

    /**
     * The accounts that hold this role.
     *
     * The Laratrust service provider registers the very same
     * relation at runtime (`Model::resolveRelationUsing()`); it is
     * declared here as well so the static analyser knows about it.
     *
     * @return MorphToMany<User, $this>
     */
    public function users(): MorphToMany
    {
        return $this->morphedByMany(
            User::class,
            'user',
            config('laratrust.tables.role_user'),
            config('laratrust.foreign_keys.role'),
            config('laratrust.foreign_keys.user'),
        );
    }
}
