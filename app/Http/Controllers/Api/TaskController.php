<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskActivity;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use App\Notifications\TaskAssignedNotification;

class TaskController extends Controller
{
    /**
     * Create a new task.
     */
    public function store(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('createTask', $project);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'priority' => ['sometimes', 'in:low,medium,high,urgent'],
            'due_date' => ['nullable', 'date'],
        ]);

        // Verify that the assignee belongs to this project.
        if (!empty($validated['assigned_to'])) {
            $isMember = $project->members()
                ->where('users.id', $validated['assigned_to'])
                ->exists();

            $isOwner = (int) $project->owner_id
                === (int) $validated['assigned_to'];

            if (!$isMember && !$isOwner) {
                return response()->json([
                    'message' => 'Assigned user must belong to this project.',
                ], 422);
            }
        }

        $task = $project->tasks()->create([
            ...$validated,
            'created_by' => $request->user()->id,
            'status' => 'todo',
        ]);

        // Record task creation.
        $this->recordActivity(
            $task,
            $request,
            'task_created',
            [
                'title' => $task->title,
            ]
        );
        // Notify the assigned developer.
if ($task->assigned_to) {
    $assignee = \App\Models\User::find($task->assigned_to);

    if ($assignee) {
        $assignee->notify(
            new TaskAssignedNotification($task)
        );
    }
}

        return response()->json([
            'message' => 'Task created successfully.',
            'task' => $task->load(['creator', 'assignee']),
        ], 201);
    }

    /**
     * Update task details.
     */
    public function update(
        Request $request,
        Project $project,
        Task $task
    ): JsonResponse {

        if ((int) $task->project_id !== (int) $project->id) {
            abort(404);
        }

        Gate::authorize('updateTask', [$project, $task]);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'priority' => ['sometimes', 'in:low,medium,high,urgent'],
            'due_date' => ['sometimes', 'nullable', 'date'],
        ]);

        $oldAssignee = $task->assigned_to;
        $oldValues = $task->only(array_keys($validated));

        $task->update($validated);
        // Notify only when the assignee changes.
if (
    $task->assigned_to &&
    (int) $oldAssignee !== (int) $task->assigned_to
) {
    $assignee = \App\Models\User::find($task->assigned_to);

    if ($assignee) {
        $assignee->notify(
            new TaskAssignedNotification($task)
        );
    }
}
        // Record activity only if something actually changed.
        if ($task->wasChanged()) {
            $this->recordActivity(
                $task,
                $request,
                'task_updated',
                [
                    'old_values' => $oldValues,
                    'new_values' => $task->only(array_keys($validated)),
                ]
            );
        }

        return response()->json([
            'message' => 'Task updated successfully.',
            'task' => $task->fresh()->load(['creator', 'assignee']),
        ]);
    }

    /**
     * Update task status.
     */
    public function updateStatus(
        Request $request,
        Project $project,
        Task $task
    ): JsonResponse {

        if ((int) $task->project_id !== (int) $project->id) {
            abort(404);
        }

        Gate::authorize('updateTask', [$project, $task]);

        $validated = $request->validate([
            'status' => [
                'required',
                'in:todo,in_progress,blocked,done',
            ],
        ]);

        $oldStatus = $task->status;

        $task->status = $validated['status'];

        if ($validated['status'] === 'done') {
            $task->completed_at = now();
        } else {
            $task->completed_at = null;
        }

        $task->save();

        // Record only actual status changes.
        if ($oldStatus !== $task->status) {
            $this->recordActivity(
                $task,
                $request,
                'status_changed',
                [
                    'old_status' => $oldStatus,
                    'new_status' => $task->status,
                ]
            );
        }

        return response()->json([
            'message' => 'Task status updated successfully.',
            'task' => $task->fresh(),
        ]);
    }

    /**
     * Delete a task.
     *
     * Deletion history will be handled after updating
     * the activity table's foreign-key relationship.
     */
    public function destroy(
    Request $request,
    Project $project,
    Task $task
): JsonResponse {
    if ((int) $task->project_id !== (int) $project->id) {
        abort(404);
    }

    Gate::authorize('deleteTask', $project);

    $taskId = $task->id;
    $taskTitle = $task->title;

    $this->recordActivity(
        $task,
        $request,
        'task_deleted',
        [
            'deleted_task_id' => $taskId,
            'title' => $taskTitle,
        ]
    );

    $task->delete();

    return response()->json([
        'message' => 'Task deleted successfully.',
    ]);
}
    /**
     * Retrieve tasks for a project.
     */
    public function index(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:todo,in_progress,blocked,done'],
            'priority' => ['sometimes', 'in:low,medium,high,urgent'],
            'assigned_to' => ['sometimes', 'integer', 'exists:users,id'],
            'due_date_from' => ['sometimes', 'date'],
            'due_date_to' => [
                'sometimes',
                'date',
                'after_or_equal:due_date_from',
            ],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = $project->tasks()
            ->with(['creator', 'assignee']);

        $query->when(
            $filters['search'] ?? null,
            function ($query, $search) {
                $query->where('title', 'like', '%' . $search . '%');
            }
        );

        $query->when(
            $filters['status'] ?? null,
            function ($query, $status) {
                $query->where('status', $status);
            }
        );

        $query->when(
            $filters['priority'] ?? null,
            function ($query, $priority) {
                $query->where('priority', $priority);
            }
        );

        $query->when(
            $filters['assigned_to'] ?? null,
            function ($query, $userId) {
                $query->where('assigned_to', $userId);
            }
        );

        $query->when(
            $filters['due_date_from'] ?? null,
            function ($query, $date) {
                $query->whereDate('due_date', '>=', $date);
            }
        );

        $query->when(
            $filters['due_date_to'] ?? null,
            function ($query, $date) {
                $query->whereDate('due_date', '<=', $date);
            }
        );

        $tasks = $query->latest()
            ->paginate(10)
            ->withQueryString();

        return response()->json([
            'message' => 'Tasks retrieved successfully.',
            'tasks' => $tasks,
        ]);
    }

    /**
     * Reusable activity logging method.
     */
    private function recordActivity(
        Task $task,
        Request $request,
        string $event,
        array $details = []
    ): void {
        TaskActivity::create([
            'project_id' => $task->project_id,
            'task_id' => $task->id,
            'user_id' => $request->user()->id,
            'event' => $event,
            'details' => $details,
        ]);
    }
}
