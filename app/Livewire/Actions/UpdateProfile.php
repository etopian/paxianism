<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Updates the authenticated user's public profile (display name, bio,
 * and avatar). Email / password updates are handled separately by
 * Fortify.
 *
 * The action is deliberately tiny: the settings page owns the input
 * shape and validation; this class owns the side-effects (file
 * storage, avatar replacement, the verified-email reset on email
 * change). Tests call it directly with a pre-validated array so we
 * don't depend on the Volt page in feature tests.
 */
class UpdateProfile
{
    /**
     * @param  array{name?: string, bio?: string|null, email?: string, avatar?: UploadedFile|null}  $data
     *
     * @throws ValidationException
     */
    public function update(User $user, array $data): User
    {
        $touched = [];

        if (array_key_exists('name', $data) && $data['name'] !== $user->name) {
            $user->name = $data['name'];
            $touched[] = 'name';
        }

        if (array_key_exists('bio', $data)) {
            $bio = $data['bio'] !== null ? trim((string) $data['bio']) : null;
            if ($bio === '') {
                $bio = null;
            }
            if ($bio !== $user->bio) {
                $user->bio = $bio;
                $touched[] = 'bio';
            }
        }

        if (array_key_exists('email', $data) && $data['email'] !== $user->email) {
            $user->email = $data['email'];
            $user->email_verified_at = null;
            $touched[] = 'email';
        }

        $avatarUploaded = ($data['avatar'] ?? null) instanceof UploadedFile;

        if (! empty($touched) || $avatarUploaded) {
            $user->save();
        }

        if ($avatarUploaded) {
            $this->replaceAvatar($user, $data['avatar']);
        }

        return $user->refresh();
    }

    /**
     * Delete the previous avatar (if any) and store the new upload
     * under `avatars/{user_id}.{ext}`. Uses the public disk so the
     * existing `Storage::disk('public')->url()` pattern in views
     * keeps working.
     */
    private function replaceAvatar(User $user, UploadedFile $file): void
    {
        $extension = $file->getClientOriginalExtension() ?: 'jpg';
        $path = sprintf('avatars/%d.%s', $user->id, $extension);

        if ($user->avatar_path !== null && Storage::disk('public')->exists($user->avatar_path)) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        Storage::disk('public')->putFileAs(
            dirname($path),
            $file,
            basename($path),
        );

        $user->forceFill(['avatar_path' => $path])->save();
    }
}
