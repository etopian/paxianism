<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Service;
use App\Models\User;

/**
 * Authorization for the services.
 *
 * A service belongs to a persona, so the question is whether the
 * account may manage the content of the persona that offers it --
 * the same rule the articles use.
 */
class ServicePolicy extends Policy
{
    /**
     * Whether the viewer may SEE the service.
     */
    public function view(?User $user, Service $service): bool
    {
        // A BLOCKED persona's services are hidden with the rest of
        // its public content -- the managers and a
        // `moderate-content` holder keep access.
        if (! $service->persona->visibleTo($user)) {
            return false;
        }

        if ($service->is_public) {
            return true;
        }

        return $user !== null && $service->persona->isManagedBy($user);
    }

    /**
     * Whether the account may edit the service.
     */
    public function update(User $user, Service $service): bool
    {
        return $this->managesPersonaContent($user, $service->persona);
    }

    /**
     * Whether the account may delete the service.
     */
    public function delete(User $user, Service $service): bool
    {
        return $this->managesPersonaContent($user, $service->persona);
    }
}
