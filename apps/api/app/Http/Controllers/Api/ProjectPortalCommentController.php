<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StorePortalCommentRequest;
use App\Http\Resources\PortalCommentResource;
use App\Mail\FileCommentMail;
use App\Models\Membership;
use App\Models\PortalComment;
use App\Models\Project;
use App\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Internal side of a project's Portal discussion thread (docs/
 * PORTAL_CONTRACT.md section 3.2, DEC-028 Q10): any staff member who
 * can view the project may read and reply — replying needs no extra
 * permission key and, per contract section 5, never notifies other
 * staff. Deleting a message is moderation: the author, the Owner or
 * an Admin.
 */
class ProjectPortalCommentController extends Controller
{
    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $comments = $project->portalComments()
            ->with('author')
            ->oldest()
            ->paginate(min($request->integer('per_page', 15), 100));

        return PortalCommentResource::collection($comments);
    }

    public function store(StorePortalCommentRequest $request, Project $project): JsonResponse
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $comment = $project->portalComments()->create([
            'author_id' => $request->user()->id,
            'author_kind' => PortalComment::AUTHOR_STAFF,
            'body' => $request->validated('body'),
        ]);

        return PortalCommentResource::make($comment->refresh()->load('author'))
            ->response()->setStatusCode(201);
    }

    public function destroy(Request $request, Project $project, int $commentId): Response
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $comment = $project->portalComments()->findOrFail($commentId);
        $user = $request->user();

        // Moderation only: the author, the Owner or an Admin (the
        // same rule as internal task comments).
        if ($comment->author_id !== $user->id && ! $user->hasRole(Role::OWNER) && ! $user->hasRole(Role::ADMIN)) {
            throw new AuthorizationException('Only the author, the Owner or an Admin can delete this comment.');
        }

        $comment->delete();

        return response()->noContent();
    }

    /** Comments pinned to one concrete file version (AP-3). */
    public function indexForFile(Request $request, Project $project, int $fileId): AnonymousResourceCollection
    {
        abort_unless($project->isVisibleTo($request->user()), 404);
        $file = $project->portalFiles()->findOrFail($fileId);

        return PortalCommentResource::collection(
            $file->comments()->with(['author', 'file'])->oldest()
                ->paginate(min($request->integer('per_page', 15), 100))
        );
    }

    public function storeForFile(StorePortalCommentRequest $request, Project $project, int $fileId): JsonResponse
    {
        abort_unless($project->isVisibleTo($request->user()), 404);
        $file = $project->portalFiles()->findOrFail($fileId);

        $comment = $project->portalComments()->create([
            'file_id' => $file->id,
            'author_id' => $request->user()->id,
            'author_kind' => PortalComment::AUTHOR_STAFF,
            'body' => $request->validated('body'),
        ]);

        // Other side: clients have no in-app inbox, so a comment on
        // a client-visible version emails the client's active
        // Portal accounts. Hidden files stay internal — no email,
        // and Portal history filters them out. Send failures never
        // break the comment itself.
        if ($file->isVisibleToClient() && $project->client_id) {
            $recipients = Membership::query()
                ->where('kind', Membership::KIND_CLIENT)
                ->where('client_id', $project->client_id)
                ->where('is_active', true)
                ->with('user')->get()
                ->map(fn (Membership $m) => $m->user)
                ->filter(fn ($user) => $user && $user->email && ($user->is_active ?? true))
                ->unique('id');
            $portalUrl = rtrim(config('app.frontend_url'), '/')
                ."/portal/projects/{$project->id}?tab=files";
            foreach ($recipients as $user) {
                try {
                    $locale = in_array($user->locale, ['vi', 'en'], true) ? $user->locale : 'en';
                    Mail::to($user->email)->send(new FileCommentMail(
                        $comment->load(['author', 'file', 'project', 'agency']),
                        $user->name, $portalUrl, $locale,
                    ));
                } catch (Throwable $e) {
                    Log::warning('File comment email failed.', [
                        'comment_id' => $comment->id, 'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return PortalCommentResource::make($comment->refresh()->load(['author', 'file']))
            ->response()->setStatusCode(201);
    }

    /** Editing is the author's alone, on file comments and thread alike. */
    public function updateForFile(StorePortalCommentRequest $request, Project $project, int $fileId, int $commentId): PortalCommentResource
    {
        abort_unless($project->isVisibleTo($request->user()), 404);
        $file = $project->portalFiles()->findOrFail($fileId);
        $comment = $file->comments()->findOrFail($commentId);
        abort_unless($comment->author_id === $request->user()->id, 403);
        $comment->update(['body' => $request->validated('body')]);

        return PortalCommentResource::make($comment->refresh()->load(['author', 'file']));
    }

    public function destroyForFile(Request $request, Project $project, int $fileId, int $commentId): Response
    {
        abort_unless($project->isVisibleTo($request->user()), 404);
        $file = $project->portalFiles()->findOrFail($fileId);
        $comment = $file->comments()->findOrFail($commentId);
        $user = $request->user();
        if ($comment->author_id !== $user->id && ! $user->hasRole(Role::OWNER) && ! $user->hasRole(Role::ADMIN)) {
            throw new AuthorizationException('Only the author, the Owner or an Admin can delete this comment.');
        }
        $comment->delete();

        return response()->noContent();
    }
}
