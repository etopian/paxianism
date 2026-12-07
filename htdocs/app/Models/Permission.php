<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Laratrust\Models\Permission as PermissionModel;

/**
 * A Laratrust permission.
 *
 * The rows are seeded by `Database\Seeders\LaratrustSeeder` (one
 * per `App\Enums\UserPermission` case) and linked to roles through
 * the `permission_role` pivot.
 *
 * @property int $id
 * @property string $name
 * @property string|null $display_name
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Role> $roles
 */
#[Fillable(['name', 'display_name', 'description'])]
class Permission extends PermissionModel
{
    /**
     * The roles that carry this permission.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            config('laratrust.tables.permission_role'),
            config('laratrust.foreign_keys.permission'),
            config('laratrust.foreign_keys.role'),
        );
    }
}
