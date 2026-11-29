<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskCommentApiTest extends TestCase
{
    use RefreshDatabase;

    private function createProjectWithOwner(): array
    {
        $owner = User::factory()->create();

        $project = Project::factory()->create([
            'owner_id' => $owner->id,
        ]);

        $task = Task::create([
    'project_id' => $project->id,
    'created_by' => $owner->id,
    'title' => 'Test Task',
    'description' => 'Task created for comment testing.',
    'status' => 'todo',
    'priority' => 'medium',
]);

        return [$owner, $project, $task];
    }

    private function addProjectMember(
        Project $project,
        User $user,
        string $role = 'developer'
    ): void {
        $project->members()->attach($user->id, [
            'role' => $role,
            'joined_at' => now(),
        ]);
    }

    public function test_project_owner_can_add_comment(): void
{
    [$owner, $project, $task] = $this->createProjectWithOwner();

    $response = $this->actingAs($owner)
        ->postJson("/api/projects/{$project->id}/tasks/{$task->id}/comments", [
            'body' => 'Please check this task.',
        ]);

    $response->assertCreated()
        ->assertJsonPath('comment.body', 'Please check this task.')
        ->assertJsonPath('comment.user.id', $owner->id);

    $this->assertDatabaseHas('task_comments', [
        'task_id' => $task->id,
        'user_id' => $owner->id,
        'body' => 'Please check this task.',
    ]);
}

public function test_project_member_can_add_comment(): void
{
    [$owner, $project, $task] = $this->createProjectWithOwner();

    $member = User::factory()->create();
    $this->addProjectMember($project, $member);

    $this->actingAs($member)
        ->postJson("/api/projects/{$project->id}/tasks/{$task->id}/comments", [
            'body' => 'I am working on this.',
        ])
        ->assertCreated();
}

public function test_non_member_cannot_add_comment(): void
{
    [$owner, $project, $task] = $this->createProjectWithOwner();

    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->postJson("/api/projects/{$project->id}/tasks/{$task->id}/comments", [
            'body' => 'Unauthorized comment.',
        ])
        ->assertForbidden();
}

public function test_unauthenticated_user_cannot_add_comment(): void
{
    [$owner, $project, $task] = $this->createProjectWithOwner();

    $this->postJson("/api/projects/{$project->id}/tasks/{$task->id}/comments", [
        'body' => 'Unauthorized comment.',
    ])->assertUnauthorized();
}

public function test_project_member_can_list_comments(): void
{
    [$owner, $project, $task] = $this->createProjectWithOwner();

    $member = User::factory()->create();
    $this->addProjectMember($project, $member);

    TaskComment::create([
        'task_id' => $task->id,
        'user_id' => $owner->id,
        'body' => 'First comment.',
    ]);

    $this->actingAs($member)
        ->getJson("/api/projects/{$project->id}/tasks/{$task->id}/comments")
        ->assertOk()
        ->assertJsonPath('comments.total', 1);
}
public function test_comment_author_can_update_own_comment(): void
{
    [$owner, $project, $task] = $this->createProjectWithOwner();

    $comment = TaskComment::create([
        'task_id' => $task->id,
        'user_id' => $owner->id,
        'body' => 'Old comment.',
    ]);

    $this->actingAs($owner)
        ->putJson("/api/projects/{$project->id}/tasks/{$task->id}/comments/{$comment->id}", [
            'body' => 'Updated comment.',
        ])
        ->assertOk()
        ->assertJsonPath('comment.body', 'Updated comment.');

    $this->assertDatabaseHas('task_comments', [
        'id' => $comment->id,
        'body' => 'Updated comment.',
    ]);
}

public function test_another_developer_cannot_update_comment(): void
{
    [$owner, $project, $task] = $this->createProjectWithOwner();

    $author = User::factory()->create();
    $otherDeveloper = User::factory()->create();

    $this->addProjectMember($project, $author);
    $this->addProjectMember($project, $otherDeveloper);

    $comment = TaskComment::create([
        'task_id' => $task->id,
        'user_id' => $author->id,
        'body' => 'Original comment.',
    ]);

    $this->actingAs($otherDeveloper)
        ->putJson("/api/projects/{$project->id}/tasks/{$task->id}/comments/{$comment->id}", [
            'body' => 'Unauthorized update.',
        ])
        ->assertForbidden();
}

public function test_comment_author_can_delete_own_comment(): void
{
    [$owner, $project, $task] = $this->createProjectWithOwner();

    $comment = TaskComment::create([
        'task_id' => $task->id,
        'user_id' => $owner->id,
        'body' => 'Delete this comment.',
    ]);

    $this->actingAs($owner)
        ->deleteJson("/api/projects/{$project->id}/tasks/{$task->id}/comments/{$comment->id}")
        ->assertOk();

    $this->assertDatabaseMissing('task_comments', [
        'id' => $comment->id,
    ]);
}

public function test_another_developer_cannot_delete_comment(): void
{
    [$owner, $project, $task] = $this->createProjectWithOwner();

    $author = User::factory()->create();
    $otherDeveloper = User::factory()->create();

    $this->addProjectMember($project, $author);
    $this->addProjectMember($project, $otherDeveloper);

    $comment = TaskComment::create([
        'task_id' => $task->id,
        'user_id' => $author->id,
        'body' => 'Protected comment.',
    ]);

    $this->actingAs($otherDeveloper)
        ->deleteJson("/api/projects/{$project->id}/tasks/{$task->id}/comments/{$comment->id}")
        ->assertForbidden();

    $this->assertDatabaseHas('task_comments', [
        'id' => $comment->id,
    ]);
}
}