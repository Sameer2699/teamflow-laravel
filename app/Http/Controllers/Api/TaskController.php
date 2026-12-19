<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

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

        // A task can only be assigned to the project owner or a project member.
        if (!empty($validated['assigned_to'])) {
            $assigneeId = (int) $validated['assigned_to'];

            $isProjectMember = $project->members()
                ->where('users.id', $assigneeId)
                ->exists();

            $isProjectOwner = (int) $project->owner_id === $assigneeId;

            if (!$isProjectMember && !$isProjectOwner) {
                return response()->json([
                    'message' => 'Assigned user must belong to this project.',
                    'errors' => [
                        'assigned_to' => [
                            'Assigned user must belong to this project.',
                        ],
                    ],
                ], 422);
            }
        }

        $task = $project->tasks()->create([
            ...$validated,
            'created_by' => $request->user()->id,
            'status' => 'todo',
        ]);

        $this->recordActivity(
            $task,
            $request,
            'task_created',
            ['title' => $task->title]
        );

        if ($task->assigned_to) {
            $assignee = User::find($task->assigned_to);

            if ($assignee) {
                $assignee->notify(
                    new TaskAssignedNotification(
                        $task,
                        (int) $request->user()->id
                    )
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
     *
     * Project owners, managers and admins can change assignments.
     * Assigned developers can update task details but cannot change assigned_to.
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

        // Check the presence of the key, not its value. This also blocks a
        // developer from clearing their own assignment with assigned_to: null.
        if (array_key_exists('assigned_to', $request->all())) {
            Gate::authorize('assignTask', $project);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'priority' => ['sometimes', 'in:low,medium,high,urgent'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'assigned_to' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:users,id',
            ],
        ]);

        // Validate the target assignee only when the assignment field is supplied.
        if (
            array_key_exists('assigned_to', $validated) &&
            $validated['assigned_to'] !== null
        ) {
            $assigneeId = (int) $validated['assigned_to'];

            $isProjectOwner = $assigneeId === (int) $project->owner_id;
            $isProjectMember = $project->members()
                ->where('users.id', $assigneeId)
                ->exists();

            if (!$isProjectOwner && !$isProjectMember) {
                return response()->json([
                    'message' => 'The selected user must be the project owner or a project member.',
                    'errors' => [
                        'assigned_to' => [
                            'The selected user must be the project owner or a project member.',
                        ],
                    ],
                ], 422);
            }
        }

        $oldAssignee = $task->assigned_to;
        $oldValues = $task->only(array_keys($validated));

        $task->update($validated);

        // Notify the new assignee only when the assignment actually changes.
        if (
            $task->assigned_to &&
            (int) $oldAssignee !== (int) $task->assigned_to
        ) {
            $assignee = User::find($task->assigned_to);

            if ($assignee) {
                $assignee->notify(
                    new TaskAssignedNotification(
                        $task,
                        (int) $request->user()->id
                    )
                );
            }
        }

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
            'status' => ['required', 'in:todo,in_progress,blocked,done'],
        ]);

        $oldStatus = $task->status;
        $task->status = $validated['status'];
        $task->completed_at = $validated['status'] === 'done' ? now() : null;
        $task->save();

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
     * Delete a task. Owners, managers and admins can delete tasks.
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

        $this->recordActivity(
            $task,
            $request,
            'task_deleted',
            [
                'deleted_task_id' => $task->id,
                'title' => $task->title,
            ]
        );

        $task->delete();

        return response()->json([
            'message' => 'Task deleted successfully.',
        ]);
    }

    /**
     * Retrieve tasks for a project with validated filters and sorting.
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
            'sort_by' => ['sometimes', 'in:created_at,title,due_date,priority,status'],
            'sort_direction' => ['sometimes', 'in:asc,desc'],
        ]);

        $query = $project->tasks()->with(['creator', 'assignee']);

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

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDirection = $filters['sort_direction'] ?? 'desc';

        if ($sortBy === 'priority') {
            $query->orderByRaw(
                "CASE priority
                    WHEN 'low' THEN 1
                    WHEN 'medium' THEN 2
                    WHEN 'high' THEN 3
                    WHEN 'urgent' THEN 4
                    ELSE 0
                END {$sortDirection}"
            );
        } else {
            $query->orderBy($sortBy, $sortDirection);
        }

        $query->orderBy('id', $sortDirection);

        $tasks = $query->paginate(10)->withQueryString();

        return response()->json([
            'message' => 'Tasks retrieved successfully.',
            'tasks' => $tasks,
        ]);
    }

    /**
     * Create a task activity record.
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
