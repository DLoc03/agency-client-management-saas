<?php

namespace App\Support;

use App\Models\Agency;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores the agency's single branding logo image on the private
 * disk (BE-021, DEC-039), following the exact discipline of
 * PaymentQrStore: agency-scoped directory, unguessable file name,
 * the real path kept on the agency row and never exposed through
 * the API — the Portal only learns THAT a logo exists and streams
 * it through its authenticated endpoint.
 */
class AgencyLogoStore
{
    public static function disk(): FilesystemAdapter
    {
        return Storage::disk(config('portal.files.disk'));
    }

    /** Store (or replace) the logo image; the old file is removed. */
    public static function store(UploadedFile $file, Agency $agency): string
    {
        $disk = self::disk();
        $directory = 'agency-'.$agency->id.'/logo';
        $storedName = Str::uuid().'.'.strtolower($file->getClientOriginalExtension());

        $path = $disk->putFileAs($directory, $file, $storedName);

        if ($agency->logo_path !== null && $agency->logo_path !== $path) {
            $disk->delete($agency->logo_path);
        }

        $agency->update(['logo_path' => $path]);

        return $path;
    }

    /** Remove the physical file and clear the column. */
    public static function delete(Agency $agency): void
    {
        if ($agency->logo_path !== null) {
            self::disk()->delete($agency->logo_path);
            $agency->update(['logo_path' => null]);
        }
    }

    /** The stored path when an image is actually present, else null. */
    public static function presentPath(Agency $agency): ?string
    {
        if ($agency->logo_path === null) {
            return null;
        }

        return self::disk()->exists($agency->logo_path) ? $agency->logo_path : null;
    }
}
