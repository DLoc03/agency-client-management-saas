<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\UploadProjectFileRequest;
use App\Http\Resources\ProjectFileResource;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Support\ProjectFileStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Internal side of project file sharing (docs/PORTAL_CONTRACT.md
 * section 3.2, DEC-028 Q10): staff see every file of a project they
 * can view — including hidden staff uploads and client uploads —
 * while uploading, toggling visibility and deleting require the
 * `portal.files.manage` permission (route middleware).
 */
class ProjectFileController extends Controller
{
    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $files = $project->portalFiles()
            ->currentVersions()
            ->with('uploader')->withCount('comments')
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 100));

        return ProjectFileResource::collection($files);
    }

    public function store(UploadProjectFileRequest $request, Project $project): JsonResponse
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $file = ProjectFileStore::store(
            $request->file('file'),
            $project,
            $request->user(),
            ProjectFile::UPLOADER_STAFF,
            $request->validated('client_visible', true),
        );

        return ProjectFileResource::make($file->refresh()->load('uploader'))
            ->response()->setStatusCode(201);
    }

    /** Version history of one logical file, newest first (AP-1). */
    public function versions(Request $request, Project $project, int $fileId): AnonymousResourceCollection
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $base = $project->portalFiles()->findOrFail($fileId);
        $versions = $project->portalFiles()
            ->where('version_group_id', $base->versionGroupId())
            ->with('uploader')->withCount('comments')
            ->orderByDesc('version_number')
            ->get();
        $current = $versions->max('version_number');
        $versions->each(fn (ProjectFile $v) => $v->is_current_version = $v->version_number === $current);

        return ProjectFileResource::collection($versions);
    }

    /** Upload a new version replacing the given file (AP-1). */
    public function storeVersion(UploadProjectFileRequest $request, Project $project, int $fileId): JsonResponse
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $base = $project->portalFiles()->findOrFail($fileId);
        $file = ProjectFileStore::storeVersion(
            $request->file('file'),
            $base,
            $request->user(),
            ProjectFile::UPLOADER_STAFF,
            $request->validated('client_visible'),
        );

        return ProjectFileResource::make($file->refresh()->load('uploader'))
            ->response()->setStatusCode(201);
    }

    public function update(Request $request, Project $project, int $fileId): ProjectFileResource
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $validated = $request->validate([
            'client_visible' => ['required', 'boolean'],
        ]);

        $file = $project->portalFiles()->findOrFail($fileId);

        // Hiding/showing is a whole-file action (AP-3 acceptance
        // fix): apply to every version in the group, otherwise an
        // older still-visible version resurfaces on the Portal as
        // the client's current version. Uploading a hidden new
        // version stays per-version (storeVersion), so internal
        // drafts still do not cover the client's visible version.
        $project->portalFiles()
            ->where('version_group_id', $file->versionGroupId())
            ->update($validated);

        return ProjectFileResource::make($file->refresh()->load('uploader'));
    }

    public function download(Request $request, Project $project, int $fileId): StreamedResponse
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $file = $project->portalFiles()->findOrFail($fileId);

        return Storage::disk(config('portal.files.disk'))
            ->download($file->stored_path, $file->original_name);
    }

    public function destroy(Request $request, Project $project, int $fileId): Response
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $file = $project->portalFiles()->findOrFail($fileId);
        ProjectFileStore::delete($file);

        return response()->noContent();
    }
}
