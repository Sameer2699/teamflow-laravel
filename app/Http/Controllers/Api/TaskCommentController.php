<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class TaskCommentController extends Controller
{
     use AuthorizesRequests;
    /**
     * Verify that the task belongs to the requested project
     * and that the authenticated user can view the project.
     */
    private function authorizeTaskAccess(
        Request $request,
        Project $project,
        Task $task
    ): void {
        abort_unless(
            (int) $task->project_id === (int) $project->id,
            404
        );

        $this->authorize('view', $project);
    }

    /**
     * List comments for a task.
     */
    public function index(
        Request $request,
        Project $project,
        Task $task
    ): JsonResponse {
        $this->authorizeTaskAccess($request, $project, $task);

        $comments = $task->comments()
            ->with('user:id,name')
            ->latest()
            ->paginate(10);

        return response()->json([
            'message' => 'Comments retrieved successfully.',
            'comments' => $comments,
        ]);
    }

    /**
     * Create a comment.
     */
    public function store(
        Request $request,
        Project $project,
        Task $task
    ): JsonResponse {
        $this->authorizeTaskAccess($request, $project, $task);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $comment = $task->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
        ]);

        $comment->load('user:id,name');

        return response()->json([
            'message' => 'Comment added successfully.',
            'comment' => $comment,
        ], 201);
    }

    /**
     * Update own comment.
     */
    public function update(
        Request $request,
        Project $project,
        Task $task,
        TaskComment $comment
    ): JsonResponse {
        $this->authorizeTaskAccess($request, $project, $task);

        abort_unless(
            (int) $comment->task_id === (int) $task->id,
            404
        );

        $user = $request->user();

        $isOwner = (int) $comment->user_id === (int) $user->id;
        $isManager = (int) $project->owner_id === (int) $user->id
            || $project->members()
                ->where('users.id', $user->id)
                ->wherePivot('role', 'manager')
                ->exists();

        abort_unless($isOwner || $isManager || $user->role === 'admin', 403);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $comment->update([
            'body' => $validated['body'],
        ]);

        $comment->load('user:id,name');

        return response()->json([
            'message' => 'Comment updated successfully.',
            'comment' => $comment,
        ]);
    }

    /**
     * Delete own comment.
     */
    public function destroy(
        Request $request,
        Project $project,
        Task $task,
        TaskComment $comment
    ): JsonResponse {
        $this->authorizeTaskAccess($request, $project, $task);

        abort_unless(
            (int) $comment->task_id === (int) $task->id,
            404
        );

        $user = $request->user();

        $isOwner = (int) $comment->user_id === (int) $user->id;
        $isManager = (int) $project->owner_id === (int) $user->id
            || $project->members()
                ->where('users.id', $user->id)
                ->wherePivot('role', 'manager')
                ->exists();

        abort_unless($isOwner || $isManager || $user->role === 'admin', 403);

        $comment->delete();

        return response()->json([
            'message' => 'Comment deleted successfully.',
        ]);
    }
}