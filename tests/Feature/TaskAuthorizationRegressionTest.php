<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TaskAuthorizationRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_developer_can_update_allowed_task_fields(): void
    {
        $owner = User::factory()->create();
        $developer = User::factory()->create();

        $project = Project::factory()->create(['owner_id' => $owner->id]);
        $project->members()->attach($developer->id, [
            'role' => 'developer',
            'joined_at' => now(),
        ]);

        $task = $project->tasks()->create([
            'created_by' => $owner->id,
            'assigned_to' => $developer->id,
            'title' => 'Original task title',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $this->actingAs($developer, 'sanctum')
            ->patchJson("/api/projects/{$project->id}/tasks/{$task->id}", [
                'title' => 'Updated by assigned developer',
                'priority' => 'high',
            ])
            ->assertOk()
            ->assertJsonPath('task.title', 'Updated by assigned developer')
            ->assertJsonPath('task.priority', 'high');
    }

    public function test_assigned_developer_cannot_reassign_task(): void
    {
        $owner = User::factory()->create();
        $developer = User::factory()->create();
        $otherDeveloper = User::factory()->create();

        $project = Project::factory()->create(['owner_id' => $owner->id]);
        $project->members()->attach([
            $developer->id => ['role' => 'developer', 'joined_at' => now()],
            $otherDeveloper->id => ['role' => 'developer', 'joined_at' => now()],
        ]);

        $task = $project->tasks()->create([
            'created_by' => $owner->id,
            'assigned_to' => $developer->id,
            'title' => 'Assigned task',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $this->actingAs($developer, 'sanctum')
            ->patchJson("/api/projects/{$project->id}/tasks/{$task->id}", [
                'assigned_to' => $otherDeveloper->id,
            ])
            ->assertForbidden();

        $this->assertSame($developer->id, $task->fresh()->assigned_to);
    }

    public function test_assigned_developer_cannot_clear_own_assignment(): void
    {
        $owner = User::factory()->create();
        $developer = User::factory()->create();

        $project = Project::factory()->create(['owner_id' => $owner->id]);
        $project->members()->attach($developer->id, [
            'role' => 'developer',
            'joined_at' => now(),
        ]);

        $task = $project->tasks()->create([
            'created_by' => $owner->id,
            'assigned_to' => $developer->id,
            'title' => 'Assigned task',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $this->actingAs($developer, 'sanctum')
            ->patchJson("/api/projects/{$project->id}/tasks/{$task->id}", [
                'assigned_to' => null,
            ])
            ->assertForbidden();

        $this->assertSame($developer->id, $task->fresh()->assigned_to);
    }

    public function test_viewer_cannot_update_task_even_if_task_is_assigned_to_them(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();

        $project = Project::factory()->create(['owner_id' => $owner->id]);
        $project->members()->attach($viewer->id, [
            'role' => 'viewer',
            'joined_at' => now(),
        ]);

        $task = $project->tasks()->create([
            'created_by' => $owner->id,
            'assigned_to' => $viewer->id,
            'title' => 'Viewer assigned task',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $this->actingAs($viewer, 'sanctum')
            ->patchJson("/api/projects/{$project->id}/tasks/{$task->id}", [
                'title' => 'Unauthorized viewer update',
            ])
            ->assertForbidden();

        $this->assertSame('Viewer assigned task', $task->fresh()->title);
    }

    public function test_removed_developer_cannot_update_task_that_remains_assigned_to_them(): void
    {
        $owner = User::factory()->create();
        $developer = User::factory()->create();

        $project = Project::factory()->create(['owner_id' => $owner->id]);
        $project->members()->attach($developer->id, [
            'role' => 'developer',
            'joined_at' => now(),
        ]);

        $task = $project->tasks()->create([
            'created_by' => $owner->id,
            'assigned_to' => $developer->id,
            'title' => 'Previously assigned task',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $project->members()->detach($developer->id);

        $this->actingAs($developer, 'sanctum')
            ->patchJson("/api/projects/{$project->id}/tasks/{$task->id}", [
                'title' => 'Unauthorized former member update',
            ])
            ->assertForbidden();

        $this->assertSame('Previously assigned task', $task->fresh()->title);
    }

    public function test_project_manager_can_reassign_task_to_another_project_member(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $currentAssignee = User::factory()->create();
        $newAssignee = User::factory()->create();

        $project = Project::factory()->create(['owner_id' => $owner->id]);
        $project->members()->attach([
            $manager->id => ['role' => 'manager', 'joined_at' => now()],
            $currentAssignee->id => ['role' => 'developer', 'joined_at' => now()],
            $newAssignee->id => ['role' => 'developer', 'joined_at' => now()],
        ]);

        $task = $project->tasks()->create([
            'created_by' => $owner->id,
            'assigned_to' => $currentAssignee->id,
            'title' => 'Task to reassign',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $this->actingAs($manager, 'sanctum')
            ->patchJson("/api/projects/{$project->id}/tasks/{$task->id}", [
                'assigned_to' => $newAssignee->id,
            ])
            ->assertOk()
            ->assertJsonPath('task.assigned_to', $newAssignee->id);

        $this->assertSame($newAssignee->id, $task->fresh()->assigned_to);
    }
}