<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import api from '../services/api';
import TaskCollaboration from './TaskCollaboration.vue';

const props = defineProps<{
    projectId: number;
    canCreateTasks: boolean;
    canManageAllTasks: boolean;
    canUpdateAssignedTasks: boolean;
    currentUserId: number | null;
}>();

interface ProjectUser {
    id: number;
    name: string;
    email: string;
    role?: string;
}

interface Task {
    id: number;
    title: string;
    description: string | null;
    status: string;
    priority: string;
    due_date: string | null;
    assignee: ProjectUser | null;
}

const tasks = ref<Task[]>([]);
const totalTasks = ref(0);

// Pagination state
const currentPage = ref(1);
const lastPage = ref(1);
const fromRecord = ref<number | null>(null);
const toRecord = ref<number | null>(null);

// Search and filter state
const search = ref('');
const filterStatus = ref('');
const filterPriority = ref('');
const filterAssignedTo = ref<number | null>(null);
const dueDateFrom = ref('');
const dueDateTo = ref('');

// Server-side sorting state
const sortBy = ref('created_at');
const sortDirection = ref('desc');

const loading = ref(false);
const error = ref('');

const showCreateForm = ref(false);
const creating = ref(false);
const createError = ref('');
const successMessage = ref('');

const assignableUsers = ref<ProjectUser[]>([]);
const membersLoading = ref(false);
const memberLoadError = ref('');

const title = ref('');
const description = ref('');
const priority = ref('medium');
const dueDate = ref('');
const assignedTo = ref<number | null>(null);

// Status update states
const updatingStatusId = ref<number | null>(null);
const statusError = ref('');
const statusSuccess = ref('');

// Expanded task collaboration panel and logged-in user
const expandedTaskId = ref<number | null>(null);

// Permission checks are supplied by ProjectDetails, based on the
// authenticated user's global role and role in this project.
const canEditTask = (task: Task): boolean => {
    if (props.canManageAllTasks) {
        return true;
    }

    return (
        props.canUpdateAssignedTasks &&
        props.currentUserId !== null &&
        task.assignee?.id === props.currentUserId
    );
};

// Edit-task form state
const editingTaskId = ref<number | null>(null);
const savingTaskId = ref<number | null>(null);
const editTitle = ref('');
const editDescription = ref('');
const editPriority = ref('medium');
const editDueDate = ref('');
const editAssignedTo = ref<number | null>(null);
const editError = ref('');
const editSuccess = ref('');

// Fetch tasks with server-side filters and pagination
const fetchTasks = async (page = currentPage.value) => {
    loading.value = true;
    error.value = '';

    try {
        const response = await api.get(
            `/projects/${props.projectId}/tasks`,
            {
                params: {
                    search: search.value.trim() || undefined,
                    status: filterStatus.value || undefined,
                    priority: filterPriority.value || undefined,
                    assigned_to: filterAssignedTo.value || undefined,
                    due_date_from: dueDateFrom.value || undefined,
                    due_date_to: dueDateTo.value || undefined,
                    sort_by: sortBy.value,
                    sort_direction: sortDirection.value,
                    page
                }
            }
        );

        const paginator = response.data.tasks;

        tasks.value = paginator.data ?? [];
        totalTasks.value = paginator.total ?? 0;
        currentPage.value = paginator.current_page ?? 1;
        lastPage.value = paginator.last_page ?? 1;
        fromRecord.value = paginator.from ?? null;
        toRecord.value = paginator.to ?? null;

    } catch (err: any) {
        error.value =
            err.response?.data?.message ||
            'Unable to load tasks.';
    } finally {
        loading.value = false;
    }
};

// Apply filters from the first page
const applyTaskFilters = () => {
    fetchTasks(1);
};

// Reset all filters
const clearTaskFilters = () => {
    search.value = '';
    filterStatus.value = '';
    filterPriority.value = '';
    filterAssignedTo.value = null;
    dueDateFrom.value = '';
    dueDateTo.value = '';

    fetchTasks(1);
};

// Fetch project owner and members for task assignment
const fetchAssignableUsers = async () => {
    memberLoadError.value = '';
    membersLoading.value = true;

    try {
        const response = await api.get(
            `/projects/${props.projectId}/members`
        );

        const owner = response.data.owner;
        const members = response.data.members ?? [];

        const users = [
            ...(owner ? [owner] : []),
            ...members
        ];

        // Avoid duplicate user IDs
        assignableUsers.value = Array.from(
            new Map(
                users.map((user: ProjectUser) => [
                    user.id,
                    user
                ])
            ).values()
        );
    } catch (err: any) {
        memberLoadError.value =
            err.response?.data?.message ||
            'Unable to load project members.';
    } finally {
        membersLoading.value = false;
    }
};

// Reset the create-task form
const resetForm = () => {
    title.value = '';
    description.value = '';
    priority.value = 'medium';
    dueDate.value = '';
    assignedTo.value = null;
    createError.value = '';
};

// Create a task
const createTask = async () => {
    createError.value = '';
    successMessage.value = '';

    if (!title.value.trim()) {
        createError.value = 'Task title is required.';
        return;
    }

    creating.value = true;

    try {
        await api.post(
            `/projects/${props.projectId}/tasks`,
            {
                title: title.value.trim(),
                description: description.value.trim() || null,
                priority: priority.value,
                due_date: dueDate.value || null,
                assigned_to: assignedTo.value
            }
        );

        successMessage.value = 'Task created successfully.';

        resetForm();
        showCreateForm.value = false;

        await fetchTasks(1);
    } catch (err: any) {
        const validationErrors = err.response?.data?.errors;

        createError.value =
            validationErrors?.title?.[0] ||
            validationErrors?.assigned_to?.[0] ||
            validationErrors?.priority?.[0] ||
            validationErrors?.due_date?.[0] ||
            err.response?.data?.message ||
            'Unable to create task.';
    } finally {
        creating.value = false;
    }
};

// Update task status
const updateTaskStatus = async (
    task: Task,
    event: Event
) => {
    const target = event.target as HTMLSelectElement;
    const newStatus = target.value;
    const oldStatus = task.status;

    if (newStatus === oldStatus) {
        return;
    }

    statusError.value = '';
    statusSuccess.value = '';
    updatingStatusId.value = task.id;

    // Optimistically update the UI while the API request runs
    task.status = newStatus;

    try {
        const response = await api.patch(
            `/projects/${props.projectId}/tasks/${task.id}/status`,
            {
                status: newStatus
            }
        );

        task.status = response.data.task?.status ?? newStatus;

        statusSuccess.value =
            `Status updated for "${task.title}".`;
    } catch (err: any) {
        // Restore the previous status if the API request fails
        task.status = oldStatus;

        statusError.value =
            err.response?.data?.message ||
            'Unable to update task status.';
    } finally {
        updatingStatusId.value = null;
    }
};

// Open the edit form and populate it with the selected task's current values
const startEditingTask = (task: Task) => {
    editingTaskId.value = task.id;
    editTitle.value = task.title;
    editDescription.value = task.description ?? '';
    editPriority.value = task.priority;
    editDueDate.value = task.due_date
        ? task.due_date.slice(0, 10)
        : '';
    editAssignedTo.value = task.assignee?.id ?? null;
    editError.value = '';
    editSuccess.value = '';
    successMessage.value = '';
};

// Close the edit form without saving
const cancelEditingTask = () => {
    editingTaskId.value = null;
    editError.value = '';
};

// Save task changes through the existing TaskController update endpoint
const saveTask = async (task: Task) => {
    editError.value = '';
    editSuccess.value = '';

    if (!editTitle.value.trim()) {
        editError.value = 'Task title is required.';
        return;
    }

    savingTaskId.value = task.id;

    try {
        const payload: Record<string, string | number | null> = {
            title: editTitle.value.trim(),
            description: editDescription.value.trim() || null,
            priority: editPriority.value,
            due_date: editDueDate.value || null,
        };

        // Only owners, managers and admins may change task assignments.
        // Do not send assigned_to at all for an assigned developer.
        if (props.canManageAllTasks) {
            payload.assigned_to = editAssignedTo.value;
        }

        const response = await api.patch(
            `/projects/${props.projectId}/tasks/${task.id}`,
            payload
        );

        const updatedTask = response.data.task as Task;
        const taskIndex = tasks.value.findIndex(
            item => item.id === task.id
        );

        if (taskIndex !== -1 && updatedTask) {
            tasks.value[taskIndex] = updatedTask;
        } else {
            await fetchTasks();
        }

        editingTaskId.value = null;
        editSuccess.value =
            `Task "${updatedTask?.title ?? editTitle.value}" updated successfully.`;

        // Refresh current page so changed filter values are reflected
        await fetchTasks();
    } catch (err: any) {
        const validationErrors = err.response?.data?.errors;

        editError.value =
            validationErrors?.title?.[0] ||
            validationErrors?.assigned_to?.[0] ||
            validationErrors?.priority?.[0] ||
            validationErrors?.due_date?.[0] ||
            err.response?.data?.message ||
            'Unable to update task.';
    } finally {
        savingTaskId.value = null;
    }
};

// Load the task list and project members
const loadProjectData = () => {
    expandedTaskId.value = null;
    currentPage.value = 1;
    fetchTasks(1);
    fetchAssignableUsers();
};

// Load the task list and project members.
onMounted(() => {
    loadProjectData();
});

watch(() => props.projectId, loadProjectData);
</script>

<template>
    <section class="mt-8 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">

        <!-- Header -->
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold text-slate-800">
                    Project Tasks
                </h2>

                <p class="text-sm text-slate-500">
                    {{ totalTasks }} total tasks
                </p>
            </div>

            <div class="flex gap-2">
                <button
                    @click="fetchTasks()"
                    :disabled="loading"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50 disabled:opacity-50"
                >
                    {{ loading ? 'Refreshing...' : 'Refresh' }}
                </button>

                <button
                    v-if="props.canCreateTasks"
                    @click="
                        showCreateForm = !showCreateForm;
                        createError = '';
                        successMessage = ''
                    "
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                >
                    {{ showCreateForm ? 'Cancel' : '+ Create Task' }}
                </button>
            </div>
        </div>

        <!-- Search and Filters -->
        <div class="mb-6 rounded-xl border border-slate-200 bg-slate-50 p-4">

            <h3 class="mb-4 text-sm font-semibold text-slate-800">
                Search and Filter Tasks
            </h3>

            <div class="grid gap-4 md:grid-cols-3">

                <!-- Search -->
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">
                        Search by title
                    </label>

                    <input
                        v-model="search"
                        type="text"
                        maxlength="255"
                        placeholder="Enter task title..."
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        @keyup.enter="applyTaskFilters"
                    />
                </div>

                <!-- Status -->
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">
                        Status
                    </label>

                    <select
                        v-model="filterStatus"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    >
                        <option value="">All Statuses</option>
                        <option value="todo">Todo</option>
                        <option value="in_progress">In Progress</option>
                        <option value="blocked">Blocked</option>
                        <option value="done">Done</option>
                    </select>
                </div>

                <!-- Priority -->
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">
                        Priority
                    </label>

                    <select
                        v-model="filterPriority"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    >
                        <option value="">All Priorities</option>
                        <option value="low">Low</option>
                        <option value="medium">Medium</option>
                        <option value="high">High</option>
                        <option value="urgent">Urgent</option>
                    </select>
                </div>

                <!-- Assignee -->
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">
                        Assigned To
                    </label>

                    <select
                        v-model="filterAssignedTo"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    >
                        <option :value="null">All Users</option>

                        <option
                            v-for="user in assignableUsers"
                            :key="user.id"
                            :value="user.id"
                        >
                            {{ user.name }}
                        </option>
                    </select>
                </div>

                <!-- Due Date From -->
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">
                        Due Date From
                    </label>

                    <input
                        v-model="dueDateFrom"
                        type="date"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    />
                </div>

                <!-- Due Date To -->
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">
                        Due Date To
                    </label>

                    <input
                        v-model="dueDateTo"
                        type="date"
                        :min="dueDateFrom || undefined"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    />
                </div>

                <!-- Sort By -->
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">
                        Sort By
                    </label>

                    <select
                        v-model="sortBy"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    >
                        <option value="created_at">Created Date</option>
                        <option value="title">Title</option>
                        <option value="due_date">Due Date</option>
                        <option value="priority">Priority</option>
                        <option value="status">Status</option>
                    </select>
                </div>

                <!-- Sort Direction -->
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">
                        Sort Direction
                    </label>

                    <select
                        v-model="sortDirection"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    >
                        <option value="asc">Ascending</option>
                        <option value="desc">Descending</option>
                    </select>
                </div>

            </div>

            <p
                v-if="dueDateFrom && dueDateTo && dueDateTo < dueDateFrom"
                class="mt-3 text-sm text-red-600"
            >
                The end date cannot be earlier than the start date.
            </p>

            <div class="mt-4 flex flex-wrap gap-2">

                <button
                    @click="applyTaskFilters"
                    :disabled="loading || (!!dueDateFrom && !!dueDateTo && dueDateTo < dueDateFrom)"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                >
                    Apply Filters & Sorting
                </button>

                <button
                    @click="clearTaskFilters"
                    :disabled="loading"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm text-slate-700 hover:bg-slate-100 disabled:opacity-50"
                >
                    Clear Filters
                </button>

            </div>
        </div>

        <!-- Create Task Success -->
        <p
            v-if="successMessage"
            role="status"
            aria-live="polite"
            class="mb-4 rounded-lg bg-green-50 p-3 text-sm text-green-700"
        >
            {{ successMessage }}
        </p>

        <!-- Edit Task Success -->
        <p
            v-if="editSuccess"
            class="mb-4 rounded-lg bg-green-50 p-3 text-sm text-green-700"
        >
            {{ editSuccess }}
        </p>

        <!-- Status Success -->
        <p
            v-if="statusSuccess"
            class="mb-4 rounded-lg bg-green-50 p-3 text-sm text-green-700"
        >
            {{ statusSuccess }}
        </p>

        <!-- Status Error -->
        <p
            v-if="statusError"
            role="alert"
            aria-live="assertive"
            class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-600"
        >
            {{ statusError }}
        </p>

        <!-- Create Task Form -->
        <div
            v-if="showCreateForm && props.canCreateTasks"
            class="mb-6 rounded-xl border border-slate-200 bg-slate-50 p-5"
        >
            <h3 class="mb-4 font-semibold text-slate-800">
                Create New Task
            </h3>

            <form @submit.prevent="createTask">
                <!-- Task Title -->
                <div class="mb-4">
                    <label class="mb-1 block text-sm font-medium text-slate-700">
                        Task Title *
                    </label>

                    <input
                        v-model="title"
                        type="text"
                        maxlength="255"
                        required
                        placeholder="Enter task title"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    />
                </div>

                <!-- Description -->
                <div class="mb-4">
                    <label class="mb-1 block text-sm font-medium text-slate-700">
                        Description
                    </label>

                    <textarea
                        v-model="description"
                        rows="3"
                        placeholder="Enter task description"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    ></textarea>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <!-- Priority -->
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">
                            Priority
                        </label>

                        <select
                            v-model="priority"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                            <option value="urgent">Urgent</option>
                        </select>
                    </div>

                    <!-- Due Date -->
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">
                            Due Date
                        </label>

                        <input
                            v-model="dueDate"
                            type="date"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        />
                    </div>

                    <!-- Assigned User -->
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">
                            Assign To
                        </label>

                        <select
                            v-model="assignedTo"
                            :disabled="membersLoading"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:cursor-wait disabled:bg-slate-100"
                        >
                            <option :value="null">{{ membersLoading ? 'Loading members...' : 'Unassigned' }}</option>

                            <option
                                v-for="user in assignableUsers"
                                :key="user.id"
                                :value="user.id"
                            >
                                {{ user.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <div
                    v-if="membersLoading"
                    class="mt-3 flex items-center gap-2 text-xs text-slate-500"
                    role="status"
                    aria-live="polite"
                >
                    <span class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent"></span>
                    Loading project members...
                </div>
                <div
                    v-else-if="memberLoadError"
                    class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-red-50 p-3"
                    role="alert"
                    aria-live="assertive"
                >
                    <p class="text-sm text-red-700">{{ memberLoadError }}</p>
                    <button
                        type="button"
                        @click="fetchAssignableUsers"
                        :disabled="membersLoading"
                        class="rounded-md border border-red-300 bg-white px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-100 disabled:opacity-50"
                    >
                        Retry
                    </button>
                </div>

                <p
                    v-if="createError"
                    class="mt-3 text-sm text-red-600"
                >
                    {{ createError }}
                </p>

                <div class="mt-5 flex gap-2">
                    <button
                        type="submit"
                        :disabled="creating"
                        class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                    >
                        {{ creating ? 'Creating...' : 'Create Task' }}
                    </button>

                    <button
                        type="button"
                        @click="showCreateForm = false"
                        class="rounded-lg border border-slate-300 px-5 py-2 text-sm text-slate-700 hover:bg-slate-100"
                    >
                        Cancel
                    </button>
                </div>
            </form>
        </div>

        <!-- Loading -->
        <div
            v-if="loading"
            class="flex items-center justify-center gap-3 py-8 text-sm text-slate-500"
            role="status"
            aria-live="polite"
            aria-busy="true"
        >
            <span class="h-5 w-5 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent"></span>
            Loading tasks...
        </div>

        <!-- List Error -->
        <div
            v-else-if="error"
            class="rounded-lg border border-red-200 bg-red-50 p-4"
            role="alert"
            aria-live="assertive"
        >
            <p class="text-sm text-red-700">{{ error }}</p>
            <button
                type="button"
                @click="fetchTasks()"
                :disabled="loading"
                class="mt-3 rounded-lg border border-red-300 bg-white px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-100 disabled:opacity-50"
            >
                Retry loading tasks
            </button>
        </div>

        <!-- Empty State -->
        <div
            v-else-if="tasks.length === 0"
            class="rounded-lg border border-dashed border-slate-300 px-4 py-8 text-center"
        >
            <p class="text-sm text-slate-600">
                No tasks found for the selected filters.
            </p>
            <p class="mt-1 text-xs text-slate-500">
                Try clearing your filters or create a task if you have permission.
            </p>
            <button
                type="button"
                @click="clearTaskFilters"
                :disabled="loading"
                class="mt-4 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:opacity-50"
            >
                Clear Filters
            </button>
        </div>

        <!-- Task List -->
        <div v-else class="space-y-3">
            <div
                v-for="task in tasks"
                :key="task.id"
                class="rounded-lg border border-slate-200 p-4"
            >
                <!-- Task Title and Status Badge -->
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-medium text-slate-800">
                            {{ task.title }}
                        </h3>

                        <p
                            v-if="task.description"
                            class="mt-1 text-sm text-slate-500"
                        >
                            {{ task.description }}
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            v-if="canEditTask(task) && editingTaskId !== task.id"
                            @click="startEditingTask(task)"
                            :disabled="savingTaskId !== null"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                        >
                            Edit
                        </button>

                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700">
                            {{ task.status.replace('_', ' ') }}
                        </span>
                    </div>
                </div>

                <!-- Edit Task Form -->
                <div
                    v-if="editingTaskId === task.id && canEditTask(task)"
                    class="mt-4 rounded-lg border border-indigo-100 bg-indigo-50/40 p-4"
                >
                    <h4 class="mb-4 text-sm font-semibold text-slate-800">
                        Edit Task
                    </h4>

                    <form @submit.prevent="saveTask(task)">
                        <div class="mb-4">
                            <label class="mb-1 block text-xs font-medium text-slate-700">
                                Task Title *
                            </label>
                            <input
                                v-model="editTitle"
                                type="text"
                                maxlength="255"
                                required
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                            />
                        </div>

                        <div class="mb-4">
                            <label class="mb-1 block text-xs font-medium text-slate-700">
                                Description
                            </label>
                            <textarea
                                v-model="editDescription"
                                rows="3"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                            ></textarea>
                        </div>

                        <div class="grid gap-4 md:grid-cols-3">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-slate-700">
                                    Priority
                                </label>
                                <select
                                    v-model="editPriority"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                >
                                    <option value="low">Low</option>
                                    <option value="medium">Medium</option>
                                    <option value="high">High</option>
                                    <option value="urgent">Urgent</option>
                                </select>
                            </div>

                            <div>
                                <label class="mb-1 block text-xs font-medium text-slate-700">
                                    Due Date
                                </label>
                                <input
                                    v-model="editDueDate"
                                    type="date"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                />
                            </div>

                            <div v-if="props.canManageAllTasks">
                                <label class="mb-1 block text-xs font-medium text-slate-700">
                                    Assign To
                                </label>
                                <select
                                    v-model="editAssignedTo"
                                    :disabled="membersLoading"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:cursor-wait disabled:bg-slate-100"
                                >
                                    <option :value="null">{{ membersLoading ? 'Loading members...' : 'Unassigned' }}</option>
                                    <option
                                        v-for="user in assignableUsers"
                                        :key="user.id"
                                        :value="user.id"
                                    >
                                        {{ user.name }}
                                    </option>
                                </select>
                            </div>

                            <div v-else>
                                <label class="mb-1 block text-xs font-medium text-slate-700">
                                    Assigned To
                                </label>
                                <p class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600">
                                    {{ task.assignee?.name || 'Unassigned' }}
                                </p>
                            </div>
                        </div>

                        <template v-if="props.canManageAllTasks">
                            <div
                                v-if="membersLoading"
                                class="mt-3 flex items-center gap-2 text-xs text-slate-500"
                                role="status"
                                aria-live="polite"
                            >
                                <span class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent"></span>
                                Loading project members...
                            </div>
                            <div
                                v-else-if="memberLoadError"
                                class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-red-50 p-3"
                                role="alert"
                                aria-live="assertive"
                            >
                                <p class="text-xs text-red-700">{{ memberLoadError }}</p>
                                <button
                                    type="button"
                                    @click="fetchAssignableUsers"
                                    :disabled="membersLoading"
                                    class="rounded-md border border-red-300 bg-white px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-100 disabled:opacity-50"
                                >
                                    Retry
                                </button>
                            </div>
                        </template>

                        <p
                            v-if="editError"
                            class="mt-3 text-sm text-red-600"
                        >
                            {{ editError }}
                        </p>

                        <div class="mt-4 flex gap-2">
                            <button
                                type="submit"
                                :disabled="savingTaskId !== null"
                                class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                            >
                                {{ savingTaskId === task.id ? 'Saving...' : 'Save Changes' }}
                            </button>

                            <button
                                type="button"
                                @click="cancelEditingTask"
                                :disabled="savingTaskId !== null"
                                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                            >
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Task Metadata and Status Control -->
                <div class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-3 text-xs text-slate-500">
                    <span>
                        Priority: {{ task.priority }}
                    </span>

                    <span>
                        Assigned to: {{ task.assignee?.name || 'Unassigned' }}
                    </span>

                    <span v-if="task.due_date">
                        Due: {{ task.due_date }}
                    </span>

                    <!-- Status Control -->
                    <div class="flex items-center gap-2">
                        <label class="font-medium text-slate-700">
                            Status:
                        </label>

                        <select
                            v-if="canEditTask(task)"
                            :value="task.status"
                            @change="updateTaskStatus(task, $event)"
                            :disabled="updatingStatusId !== null"
                            class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs disabled:opacity-50"
                        >
                            <option value="todo">Todo</option>
                            <option value="in_progress">In Progress</option>
                            <option value="blocked">Blocked</option>
                            <option value="done">Done</option>
                        </select>

                        <span
                            v-else
                            class="rounded-md bg-slate-100 px-2 py-1.5 text-xs capitalize text-slate-600"
                        >
                            {{ task.status.replace('_', ' ') }}
                        </span>

                        <span
                            v-if="updatingStatusId === task.id"
                            class="text-indigo-600"
                        >
                            Updating...
                        </span>
                    </div>
                </div>

                <!-- Comments and Activity -->
                <div class="mt-4 border-t border-slate-100 pt-3">
                    <button
                        @click="
                            expandedTaskId =
                                expandedTaskId === task.id
                                    ? null
                                    : task.id
                        "
                        class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                    >
                        {{
                            expandedTaskId === task.id
                                ? 'Hide Discussion & Activity'
                                : 'Comments & Activity'
                        }}
                    </button>

                    <TaskCollaboration
                        v-if="expandedTaskId === task.id"
                        :project-id="props.projectId"
                        :task-id="task.id"
                        :current-user-id="props.currentUserId"
                    />
                </div>
            </div>
        </div>

        <!-- Server-side Pagination -->
        <div
            v-if="!loading && totalTasks > 0"
            class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4"
        >
            <p class="text-sm text-slate-500">
                Showing {{ fromRecord }}–{{ toRecord }}
                of {{ totalTasks }} tasks
            </p>

            <div class="flex items-center gap-2">

                <button
                    @click="fetchTasks(currentPage - 1)"
                    :disabled="currentPage <= 1 || loading"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                >
                    Previous
                </button>

                <span class="px-2 text-sm text-slate-600">
                    Page {{ currentPage }} of {{ lastPage }}
                </span>

                <button
                    @click="fetchTasks(currentPage + 1)"
                    :disabled="currentPage >= lastPage || loading"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                >
                    Next
                </button>

            </div>
        </div>

    </section>
</template>
