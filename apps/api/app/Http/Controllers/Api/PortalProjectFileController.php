<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResolvesPortalProject;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\UploadProjectFileRequest;
use App\Http\Resources\ProjectFileResource;
use App\Models\ProjectFile;
use App\Support\ApiError;
use App\Support\DownloadLock;
use App\Support\ProjectFileStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal file sharing (docs/PORTAL_CONTRACT.md section 3.1,
 * DEC-028 Q3/Q4): the client lists and downloads the files shared
 * on their projects, uploads files for the agency, and may delete
 * files their own side uploaded. Staff files the agency chose to
 * hide are indistinguishable from missing ones (404).
 */
class PortalProjectFileController extends Controller
{
    use ResolvesPortalProject;

    public function index(Request $request, int $projectId): AnonymousResourceCollection
    {
        $project = $this->portalProject($projectId);

        $files = $project->portalFiles()
            ->currentVersions(clientVisibleOnly: true)
            ->with('uploader')->withCount('comments')
            ->where('client_visible', true)
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 100));

        return ProjectFileResource::collection($files);
    }

    public function store(UploadProjectFileRequest $request, int $projectId): JsonResponse
    {
        $project = $this->portalProject($projectId);

        // Client uploads are always visible to the agency; the
        // client_visible input only exists on the staff endpoint.
        $file = ProjectFileStore::store(
            $request->file('file'),
            $project,
            $request->user(),
            ProjectFile::UPLOADER_CLIENT,
        );

        return ProjectFileResource::make($file->refresh()->load('uploader'))
            ->response()->setStatusCode(201);
    }

    /** Version history the client may see, newest first (AP-1). */
    public function versions(int $projectId, int $fileId): AnonymousResourceCollection
    {
        $project = $this->portalProject($projectId);
        $base = $project->portalFiles()->findOrFail($fileId);
        abort_unless($base->isVisibleToClient(), 404);

        $versions = $project->portalFiles()
            ->where('version_group_id', $base->versionGroupId())
            ->where('client_visible', true)
            ->with('uploader')->withCount('comments')
            ->orderByDesc('version_number')
            ->get();
        $current = $versions->max('version_number');
        $versions->each(fn (ProjectFile $v) => $v->is_current_version = $v->version_number === $current);

        return ProjectFileResource::collection($versions);
    }

    /**
     * The client may add a version only to files its own side
     * uploaded — agency deliverables stay agency-owned (404,
     * mirroring delete).
     */
    public function storeVersion(UploadProjectFileRequest $request, int $projectId, int $fileId): JsonResponse
    {
        $project = $this->portalProject($projectId);
        $base = $project->portalFiles()->findOrFail($fileId);
        abort_unless($base->uploader_kind === ProjectFile::UPLOADER_CLIENT, 404);
        // A file staff hid is indistinguishable from missing,
        // even for the client side that uploaded it (FIX-091).
        abort_unless($base->isVisibleToClient(), 404);

        $file = ProjectFileStore::storeVersion(
            $request->file('file'),
            $base,
            $request->user(),
            ProjectFile::UPLOADER_CLIENT,
        );

        return ProjectFileResource::make($file->refresh()->load('uploader'))
            ->response()->setStatusCode(201);
    }

    public function download(Request $request, int $projectId, int $fileId): StreamedResponse|JsonResponse
    {
        $project = $this->portalProject($projectId);
        $file = $project->portalFiles()->findOrFail($fileId);

        abort_unless($file->isVisibleToClient(), 404);

        // AP-4 (DEC-042): an armed payment lock blocks the client
        // download server-side while project invoices are still
        // owed; the file stays listed with its lock state so the
        // client sees what to pay. Staff downloads never block.
        $lock = DownloadLock::state($file, $request);
        if ($lock['effective_locked']) {
            return ApiError::respond('FILE_DOWNLOAD_LOCKED', 403, [
                'outstanding_invoices' => $lock['outstanding_invoices'],
            ]);
        }

        return Storage::disk(config('portal.files.disk'))
            ->download($file->stored_path, $file->original_name);
    }

    public function destroy(int $projectId, int $fileId): Response
    {
        $project = $this->portalProject($projectId);
        $file = $project->portalFiles()->findOrFail($fileId);

        // The client side may only remove files its own side
        // uploaded; agency files are out of reach (404, as if the
        // delete surface did not exist for them).
        abort_unless($file->uploader_kind === ProjectFile::UPLOADER_CLIENT, 404);
        abort_unless($file->isVisibleToClient(), 404);

        ProjectFileStore::delete($file);

        return response()->noContent();
    }
}
