<?php

namespace App\Support;

use App\Models\PlatformUser;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores the identity's single profile picture on the private disk
 * (FE-052), following the exact discipline of AgencyLogoStore
 * (BE-021): owner-scoped directory, unguessable file name, the real
 * path kept on the user row and never exposed through the API —
 * clients only learn THAT an avatar exists and stream it through
 * their authenticated endpoint.
 */
class UserAvatarStore
{
    public static function disk(): FilesystemAdapter
    {
        return Storage::disk(config('portal.files.disk'));
    }

    /** Store (or replace) the avatar image; the old file is removed. */
    public static function store(UploadedFile $file, User|PlatformUser $user): string
    {
        $disk = self::disk();
        // FE-053: platform accounts are their own realm/table, so
        // their files live under a separate prefix — ids never clash
        // with user identities.
        $directory = ($user instanceof PlatformUser ? 'platform-user-' : 'user-').$user->id.'/avatar';
        $storedName = Str::uuid().'.'.strtolower($file->getClientOriginalExtension());

        $path = $disk->putFileAs($directory, $file, $storedName);

        if ($user->avatar_path !== null && $user->avatar_path !== $path) {
            $disk->delete($user->avatar_path);
        }

        $user->update(['avatar_path' => $path]);

        return $path;
    }

    /** Remove the physical file and clear the column. */
    public static function delete(User|PlatformUser $user): void
    {
        if ($user->avatar_path !== null) {
            self::disk()->delete($user->avatar_path);
            $user->update(['avatar_path' => null]);
        }
    }

    /** The stored path when an image is actually present, else null. */
    public static function presentPath(User|PlatformUser $user): ?string
    {
        if ($user->avatar_path === null) {
            return null;
        }

        return self::disk()->exists($user->avatar_path) ? $user->avatar_path : null;
    }
}
