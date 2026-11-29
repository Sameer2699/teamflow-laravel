<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskActivityApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_creation_generates_activity(): void
    {
        $owner = User::factory()->create();

        $project = Project::factory()->create([
            'owner_id' => $owner->id,
        ]);

        $response = $this->actingAs($owner)->postJson(
            "/api/projects/{$project->id}/tasks",
            [
                'title' => 'Create Login API',
                'priority' => 'high',
            ]
        );

        $response->assertCreated();

        $taskId = $response->json('task.id');

        $this->assertDatabaseHas('task_activities', [
            'project_id' => $project->id,
            'task_id' => $taskId,
            'user_id' => $owner->id,
            'event' => 'task_created',
        ]);
    }

    public function test_status_change_generates_activity(): void
    {
        $owner = User::factory()->create();

        $project = Project::factory()->create([
            'owner_id' => $owner->id,
        ]);

        $task = $project->tasks()->create([
            'created_by' => $owner->id,
            'title' => 'Develop Login API',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $this->actingAs($owner)
            ->patchJson(
                "/api/projects/{$project->id}/tasks/{$task->id}/status",
                ['status' => 'in_progress']
            )
            ->assertOk();

        $this->assertDatabaseHas('task_activities', [
            'project_id' => $project->id,
            'task_id' => $task->id,
            'user_id' => $owner->id,
            'event' => 'status_changed',
        ]);
    }

    public function test_task_deletion_preserves_activity_history(): void
    {
        $owner = User::factory()->create();

        $project = Project::factory()->create([
            'owner_id' => $owner->id,
        ]);

        $task = $project->tasks()->create([
            'created_by' => $owner->id,
            'title' => 'Task to delete',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $taskId = $task->id;

        $this->actingAs($owner)
            ->deleteJson(
                "/api/projects/{$project->id}/tasks/{$task->id}"
            )
            ->assertOk();

        $this->assertDatabaseMissing('tasks', [
            'id' => $taskId,
        ]);

        $activity = TaskActivity::where('event', 'task_deleted')
            ->where('project_id', $project->id)
            ->first();

        $this->assertNotNull($activity);
        $this->assertNull($activity->task_id);
        $this->assertSame($project->id, $activity->project_id);
        $this->assertSame($taskId, $activity->details['deleted_task_id']);
        $this->assertSame('Task to delete', $activity->details['title']);
    }

    public function test_project_member_can_view_project_activity_history(): void
    {
        $owner = User::factory()->create();
        $developer = User::factory()->create();

        $project = Project::factory()->create([
            'owner_id' => $owner->id,
        ]);

        $project->members()->attach($developer->id, [
            'role' => 'developer',
            'joined_at' => now(),
        ]);

        TaskActivity::create([
            'project_id' => $project->id,
            'task_id' => null,
            'user_id' => $owner->id,
            'event' => 'task_deleted',
            'details' => [
                'title' => 'Deleted task',
            ],
        ]);

        $this->actingAs($developer)
            ->getJson("/api/projects/{$project->id}/activities")
            ->assertOk()
            ->assertJsonPath('message', 'Project activities retrieved successfully.')
            ->assertJsonPath('activities.total', 1)
            ->assertJsonPath('activities.data.0.event', 'task_deleted');
    }
}
