<?php

namespace App\Support;

use App\Models\Agency;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores the agency's single bank-transfer QR image on the private
 * disk (docs/WORKSPACE_SETTINGS_CONTRACT.md D5), following the same
 * layout discipline as ProjectFileStore: agency-scoped directory,
 * unguessable file name, the real path kept on the agency row and
 * never exposed through the API.
 */
class PaymentQrStore
{
    public static function disk(): FilesystemAdapter
    {
        return Storage::disk(config('portal.files.disk'));
    }

    /** Store (or replace) the QR image; the old file is removed. */
    public static function store(UploadedFile $file, Agency $agency): string
    {
        $disk = self::disk();
        $directory = 'agency-'.$agency->id.'/payment-qr';
        $storedName = Str::uuid().'.'.strtolower($file->getClientOriginalExtension());

        $path = $disk->putFileAs($directory, $file, $storedName);

        if ($agency->payment_qr_path !== null && $agency->payment_qr_path !== $path) {
            $disk->delete($agency->payment_qr_path);
        }

        $agency->update(['payment_qr_path' => $path]);

        return $path;
    }

    /** Remove the physical file and clear the column. */
    public static function delete(Agency $agency): void
    {
        if ($agency->payment_qr_path !== null) {
            self::disk()->delete($agency->payment_qr_path);
            $agency->update(['payment_qr_path' => null]);
        }
    }

    /** The stored path when an image is actually present, else null. */
    public static function presentPath(Agency $agency): ?string
    {
        if ($agency->payment_qr_path === null) {
            return null;
        }

        return self::disk()->exists($agency->payment_qr_path) ? $agency->payment_qr_path : null;
    }
}
