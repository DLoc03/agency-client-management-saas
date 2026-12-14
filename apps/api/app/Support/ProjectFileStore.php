<?php

namespace App\Support;

use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores an uploaded project file on the private disk and records
 * its metadata (docs/PORTAL_CONTRACT.md section 2.2). Shared by the
 * staff and Portal upload endpoints so both sides follow the same
 * layout: agency/project scoped path, unguessable file name, real
 * mime/size taken from the uploaded file itself.
 */
class ProjectFileStore
{
    public static function store(
        UploadedFile $file,
        Project $project,
        User $uploader,
        string $uploaderKind,
        bool $clientVisible = true,
    ): ProjectFile {
        $disk = Storage::disk(config('portal.files.disk'));
        $directory = 'agency-'.$project->agency_id.'/project-'.$project->id;
        $storedName = Str::uuid().'.'.strtolower($file->getClientOriginalExtension());

        $path = $disk->putFileAs($directory, $file, $storedName);

        $created = ProjectFile::create([
            'project_id' => $project->id,
            'uploaded_by' => $uploader->id,
            'uploader_kind' => $uploaderKind,
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => $path,
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'client_visible' => $clientVisible,
            'version_number' => 1,
        ]);
        // A fresh upload is version 1 of its own group (DEC-042).
        $created->update(['version_group_id' => $created->id]);

        return $created;
    }

    /**
     * Upload a new version of an existing file (AP-1, DEC-042):
     * same group, next version_number (counting soft-deleted rows
     * so numbers are never reused), visibility inherited from the
     * base version unless explicitly overridden.
     */
    public static function storeVersion(
        UploadedFile $file,
        ProjectFile $base,
        User $uploader,
        string $uploaderKind,
        ?bool $clientVisible = null,
    ): ProjectFile {
        return DB::transaction(function () use ($file, $base, $uploader, $uploaderKind, $clientVisible) {
            $groupId = $base->versionGroupId();
            $next = (int) ProjectFile::withTrashed()
                ->where('version_group_id', $groupId)
                ->lockForUpdate()
                ->max('version_number') + 1;

            $disk = Storage::disk(config('portal.files.disk'));
            $directory = 'agency-'.$base->agency_id.'/project-'.$base->project_id;
            $storedName = Str::uuid().'.'.strtolower($file->getClientOriginalExtension());
            $path = $disk->putFileAs($directory, $file, $storedName);

            return ProjectFile::create([
                'project_id' => $base->project_id,
                'uploaded_by' => $uploader->id,
                'uploader_kind' => $uploaderKind,
                'original_name' => $file->getClientOriginalName(),
                'stored_path' => $path,
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
                'client_visible' => $clientVisible ?? (bool) $base->client_visible,
                'version_group_id' => $groupId,
                'version_number' => $next,
            ]);
        });
    }

    /** Soft-delete the record and remove the physical file. */
    public static function delete(ProjectFile $file): void
    {
        Storage::disk(config('portal.files.disk'))->delete($file->stored_path);
        $file->delete();
    }
}
