<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TaskActivityController extends Controller
{
    public function index(
        Request $request,
        Project $project,
        Task $task
    ): JsonResponse {

        // Ensure the task belongs to the requested project.
        if ((int) $task->project_id !== (int) $project->id) {
            abort(404);
        }

        // Only project members and authorized users can view history.
        Gate::authorize('view', $project);

        $activities = $task->activities()
            ->with('user:id,name')
            ->latest()
            ->paginate(10);

        return response()->json([
            'message' => 'Task activities retrieved successfully.',
            'activities' => $activities,
        ]);
    }

    public function projectActivities(
    Request $request,
    Project $project
): JsonResponse {

    // Verify project access.
    Gate::authorize('view', $project);

    // Retrieve all project activities.
    $activities = $project->activities()
        ->with('user:id,name')
        ->latest()
        ->paginate(15);

    return response()->json([
        'message' => 'Project activities retrieved successfully.',
        'activities' => $activities,
    ]);
}
}
