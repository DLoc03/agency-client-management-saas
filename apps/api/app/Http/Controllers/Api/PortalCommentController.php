<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResolvesPortalProject;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StorePortalCommentRequest;
use App\Http\Resources\PortalCommentResource;
use App\Models\PortalComment;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Portal side of a project's discussion thread (docs/
 * PORTAL_CONTRACT.md sections 3.1/5, DEC-028 Q5). One thread per
 * project, shared with the staff side. A client comment notifies
 * the project manager and the project's staff members in-app
 * (portal.comment); no email is sent in the MVP.
 */
class PortalCommentController extends Controller
{
    use ResolvesPortalProject;

    public function index(Request $request, int $projectId): AnonymousResourceCollection
    {
        $project = $this->portalProject($projectId);

        // Conversation order: oldest first, newest at the end.
        $comments = $project->portalComments()
            ->with('author')
            ->oldest()
            ->paginate(min($request->integer('per_page', 15), 100));

        return PortalCommentResource::collection($comments);
    }

    public function store(StorePortalCommentRequest $request, int $projectId): JsonResponse
    {
        $project = $this->portalProject($projectId);

        $comment = $project->portalComments()->create([
            'author_id' => $request->user()->id,
            'author_kind' => PortalComment::AUTHOR_CLIENT,
            'body' => $request->validated('body'),
        ]);

        // Recipients: the project manager plus every staff member of
        // the project (contract section 5). The Notifier itself
        // drops anyone without an active staff membership.
        Notifier::notifyMany(
            [$project->project_manager_id, ...$project->members()->pluck('users.id')->all()],
            Notifier::TYPE_PORTAL_COMMENT,
            [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'comment_id' => $comment->id,
                'actor_name' => $request->user()->name,
            ],
            actorId: $request->user()->id,
        );

        return PortalCommentResource::make($comment->refresh()->load('author'))
            ->response()->setStatusCode(201);
    }

    /** Comments pinned to one client-visible file version (AP-3). */
    public function indexForFile(Request $request, int $projectId, int $fileId): AnonymousResourceCollection
    {
        $project = $this->portalProject($projectId);
        $file = $project->portalFiles()->findOrFail($fileId);
        abort_unless($file->isVisibleToClient(), 404);

        return PortalCommentResource::collection(
            $file->comments()->with(['author', 'file'])->oldest()
                ->paginate(min($request->integer('per_page', 15), 100))
        );
    }

    public function storeForFile(StorePortalCommentRequest $request, int $projectId, int $fileId): JsonResponse
    {
        $project = $this->portalProject($projectId);
        $file = $project->portalFiles()->findOrFail($fileId);
        abort_unless($file->isVisibleToClient(), 404);

        $comment = $project->portalComments()->create([
            'file_id' => $file->id,
            'author_id' => $request->user()->id,
            'author_kind' => PortalComment::AUTHOR_CLIENT,
            'body' => $request->validated('body'),
        ]);

        Notifier::notifyMany(
            [$project->project_manager_id, ...$project->members()->pluck('users.id')->all()],
            Notifier::TYPE_PORTAL_COMMENT,
            [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'comment_id' => $comment->id,
                'file_id' => $file->id,
                'file_name' => $file->original_name,
                'file_version_number' => (int) ($file->version_number ?? 1),
                'actor_name' => $request->user()->name,
            ],
            actorId: $request->user()->id,
        );

        return PortalCommentResource::make($comment->refresh()->load(['author', 'file']))
            ->response()->setStatusCode(201);
    }

    /** A client edits and deletes only its own comments. */
    public function updateForFile(StorePortalCommentRequest $request, int $projectId, int $fileId, int $commentId): PortalCommentResource
    {
        $project = $this->portalProject($projectId);
        $file = $project->portalFiles()->findOrFail($fileId);
        abort_unless($file->isVisibleToClient(), 404);
        $comment = $file->comments()->findOrFail($commentId);
        abort_unless($comment->author_id === $request->user()->id, 403);
        $comment->update(['body' => $request->validated('body')]);

        return PortalCommentResource::make($comment->refresh()->load(['author', 'file']));
    }

    public function destroyForFile(Request $request, int $projectId, int $fileId, int $commentId): Response
    {
        $project = $this->portalProject($projectId);
        $file = $project->portalFiles()->findOrFail($fileId);
        abort_unless($file->isVisibleToClient(), 404);
        $comment = $file->comments()->findOrFail($commentId);
        abort_unless($comment->author_id === $request->user()->id, 403);
        $comment->delete();

        return response()->noContent();
    }
}
