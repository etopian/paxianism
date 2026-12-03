<?php

declare(strict_types=1);

namespace App\Models;

use Laratrust\Models\Team as TeamModel;

/**
 * Laratrust's "team" model.
 *
 * The application does NOT use Laratrust's team feature -- the
 * multi-tenant team feature of the starter kit (`App\Models\Team`)
 * is a different thing entirely and is left untouched.
 *
 * This class exists purely so `config/laratrust.php` has something
 * to point at: the service provider registers a `users` relation on
 * every configured model, and pointing it at the application's own
 * `App\Models\Team` would silently graft Laratrust's pivot
 * relation onto the real team model.
 *
 * @property int|string $id
 * @property string $name
 * @property string|null $display_name
 * @property string|null $description
 */
class LaratrustTeam extends TeamModel
{
    // The fillable columns come from the parent model
    // (`name`, `display_name`, `description`).
}
