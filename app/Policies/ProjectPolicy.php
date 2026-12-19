<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class ProjectPolicy
{
    /**
     * Global administrators may perform every policy action.
     */
    public function before(User $user): ?bool
    {
        return $user->role === 'admin' ? true : null;
    }

    /**
     * Project visibility is filtered by the index controller.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Owners and project members may view a project.
     */
    public function view(User $user, Project $project): bool
    {
        return (int) $project->owner_id === (int) $user->id
            || $project->members()
                ->where('users.id', $user->id)
                ->exists();
    }

    /**
     * Any authenticated user may create their own project.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Owners and members may view the project member list.
     */
    public function viewMembers(User $user, Project $project): bool
    {
        return $this->view($user, $project);
    }

    /**
     * Only the project owner may manage membership.
     */
    public function addMember(User $user, Project $project): bool
    {
        return (int) $project->owner_id === (int) $user->id;
    }

    public function updateMemberRole(User $user, Project $project): bool
    {
        return (int) $project->owner_id === (int) $user->id;
    }

    public function removeMember(User $user, Project $project): bool
    {
        return (int) $project->owner_id === (int) $user->id;
    }

    /**
     * Project owners and managers may update project details.
     */
    public function update(User $user, Project $project): bool
    {
        if ((int) $project->owner_id === (int) $user->id) {
            return true;
        }

        return $project->members()
            ->where('users.id', $user->id)
            ->wherePivot('role', 'manager')
            ->exists();
    }

    /**
     * Only the owner may delete the project (admins pass through before()).
     */
    public function delete(User $user, Project $project): bool
    {
        return (int) $project->owner_id === (int) $user->id;
    }

    public function restore(User $user, Project $project): bool
    {
        return false;
    }

    public function forceDelete(User $user, Project $project): bool
    {
        return false;
    }

    /**
     * Owners and managers may create tasks.
     */
    public function createTask(User $user, Project $project): bool
    {
        return $this->canManageAllTasks($user, $project);
    }

    /**
     * Owners and managers may change task assignments.
     * Global administrators are already allowed by before().
     */
    public function assignTask(User $user, Project $project): bool
    {
        return $this->canManageAllTasks($user, $project);
    }

    /**
     * Owners and managers may update any task.
     * Developers may update only their own assigned tasks, and only while
     * they remain a project member with the developer role.
     */
    public function updateTask(User $user, Project $project, Task $task): bool
    {
        if ($this->canManageAllTasks($user, $project)) {
            return true;
        }

        $isProjectDeveloper = $project->members()
            ->where('users.id', $user->id)
            ->wherePivot('role', 'developer')
            ->exists();

        return $isProjectDeveloper
            && (int) $task->assigned_to === (int) $user->id;
    }

    /**
     * Owners and managers may delete tasks.
     */
    public function deleteTask(User $user, Project $project): bool
    {
        return $this->canManageAllTasks($user, $project);
    }

    /**
     * Shared role check for owner and project manager task permissions.
     */
    private function canManageAllTasks(User $user, Project $project): bool
    {
        if ((int) $project->owner_id === (int) $user->id) {
            return true;
        }

        return $project->members()
            ->where('users.id', $user->id)
            ->wherePivot('role', 'manager')
            ->exists();
    }
}
