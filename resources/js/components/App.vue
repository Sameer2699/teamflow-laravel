
<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import Login from './Login.vue';
import api from '../services/api';
import Projects from './Projects.vue';
import ProjectDetails from './ProjectDetails.vue';
import Notifications from './Notifications.vue';

// --------------------------------------------------
// Authentication
// --------------------------------------------------
const selectedProjectId = ref<number | null>(null);

interface AuthUser {
    id: number;
    name: string;
    email: string;
}

const isAuthenticated = ref(false);
const isCheckingSession = ref(true);
const currentUser = ref<AuthUser | null>(null);

const activeMenu = ref('Dashboard');

const handleLoginSuccess = async () => {
    const storedUser = sessionStorage.getItem('teamflow_user');

    currentUser.value = storedUser
        ? JSON.parse(storedUser) as AuthUser
        : null;

    isAuthenticated.value = true;
    await fetchProjects();
};

const logout = async () => {
    try {
        await api.post('/logout');
    } catch (error) {
        console.error('Logout API error:', error);
    } finally {
        sessionStorage.removeItem('teamflow_token');
        sessionStorage.removeItem('teamflow_user');

        currentUser.value = null;
        isAuthenticated.value = false;
        selectedProjectId.value = null;
        activeMenu.value = 'Dashboard';
    }
};

const validateSession = async () => {
    const token = sessionStorage.getItem('teamflow_token');

    if (!token) {
        isAuthenticated.value = false;
        isCheckingSession.value = false;
        return;
    }

    try {
        const response = await api.get('/me');

        currentUser.value = response.data.user;
        sessionStorage.setItem(
            'teamflow_user',
            JSON.stringify(response.data.user)
        );

        isAuthenticated.value = true;
        await fetchProjects();
    } catch (error) {
        sessionStorage.removeItem('teamflow_token');
        sessionStorage.removeItem('teamflow_user');

        currentUser.value = null;
        isAuthenticated.value = false;
    } finally {
        isCheckingSession.value = false;
    }
};


// --------------------------------------------------
// Interfaces
// --------------------------------------------------

interface Project {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    status: string;
    owner_id: number;
    members_count: number;
}

interface Task {
    id: number;
    project_id: number;
    title: string;
    status: 'todo' | 'in_progress' | 'blocked' | 'done';
    priority: string;
    assigned_to: number | null;
}

interface ProjectActivity {
    id: number;
    project_id: number;
    task_id: number | null;
    user_id: number | null;
    event: string;
    details: Record<string, any> | null;
    created_at: string;
    user: {
        id: number;
        name: string;
    } | null;
    project_name: string;
}

// --------------------------------------------------
// Navigation
// --------------------------------------------------

const menuItems = [
    { name: 'Dashboard', icon: '▦' },
    { name: 'Projects', icon: '▤' },
    { name: 'My Tasks', icon: '✓' },
    { name: 'Notifications', icon: '♧' },
];

// --------------------------------------------------
// Dashboard state
// --------------------------------------------------

const projects = ref<Project[]>([]);
const projectsLoading = ref(false);
const projectsError = ref('');

const activities = ref<ProjectActivity[]>([]);
const activitiesLoading = ref(false);
const activitiesError = ref('');

const tasksLoading = ref(false);
const tasksError = ref('');

const taskSummaryByProject = ref<
    Record<number, {
        total: number;
        completed: number;
        inProgress: number;
    }>
>({});

// --------------------------------------------------
// Dashboard statistics - calculated from API data
// --------------------------------------------------

const totalTasks = computed(() =>
    Object.values(taskSummaryByProject.value)
        .reduce((total, summary) => total + summary.total, 0)
);

const completedTasks = computed(() =>
    Object.values(taskSummaryByProject.value)
        .reduce((total, summary) => total + summary.completed, 0)
);

const inProgressTasks = computed(() =>
    Object.values(taskSummaryByProject.value)
        .reduce((total, summary) => total + summary.inProgress, 0)
);

const stats = computed(() => [
    {
        title: 'Total Projects',
        value: projects.value.length,
        change: 'Your accessible projects',
        icon: '▤',
    },
    {
        title: 'Total Tasks',
        value: totalTasks.value,
        change: 'Across all projects',
        icon: '☷',
    },
    {
        title: 'In Progress',
        value: inProgressTasks.value,
        change: 'Tasks currently ongoing',
        icon: '◷',
    },
    {
        title: 'Completed',
        value: completedTasks.value,
        change: 'Tasks completed',
        icon: '✓',
    },
]);

// --------------------------------------------------
// Fetch all projects
// --------------------------------------------------

const fetchProjects = async () => {
    projectsLoading.value = true;
    projectsError.value = '';

    try {
        const response = await api.get('/projects');

        projects.value = response.data.data || [];

        // Load task statistics and activities after projects load.
        await Promise.all([
            fetchProjectTasks(),
            fetchProjectActivities(),
        ]);

    } catch (error: any) {
        projectsError.value =
            error.response?.data?.message ||
            'Unable to load projects.';
    } finally {
        projectsLoading.value = false;
    }
};

// --------------------------------------------------
// Fetch all tasks for every project
// Handles Laravel pagination.
// --------------------------------------------------

const fetchProjectTasks = async () => {
    tasksLoading.value = true;
    tasksError.value = '';

    const summaries: Record<
        number,
        { total: number; completed: number; inProgress: number }
    > = {};

    try {
        await Promise.all(
            projects.value.map(async (project) => {
                try {
                    const firstResponse = await api.get(
                        `/projects/${project.id}/tasks`
                    );

                    const pagination = firstResponse.data.tasks;

                    const allTasks: Task[] = [
                        ...(pagination.data || []),
                    ];

                    const lastPage = Number(pagination.last_page || 1);

                    // Fetch remaining pages when more than 10 tasks exist.
                    for (let page = 2; page <= lastPage; page++) {
                        const response = await api.get(
                            `/projects/${project.id}/tasks`,
                            { params: { page } }
                        );

                        allTasks.push(
                            ...(response.data.tasks.data || [])
                        );
                    }

                    summaries[project.id] = {
                        total: allTasks.length,
                        completed: allTasks.filter(
                            task => task.status === 'done'
                        ).length,
                        inProgress: allTasks.filter(
                            task => task.status === 'in_progress'
                        ).length,
                    };

                } catch (error) {
                    console.error(
                        `Unable to load tasks for ${project.name}`,
                        error
                    );

                    summaries[project.id] = {
                        total: 0,
                        completed: 0,
                        inProgress: 0,
                    };

                    tasksError.value =
                        'Some project task statistics could not be loaded.';
                }
            })
        );

        taskSummaryByProject.value = summaries;

    } finally {
        tasksLoading.value = false;
    }
};

// --------------------------------------------------
// Project completion percentage
// --------------------------------------------------

const getProjectProgress = (projectId: number): number => {
    const summary = taskSummaryByProject.value[projectId];

    if (!summary || summary.total === 0) {
        return 0;
    }

    return Math.round(
        (summary.completed / summary.total) * 100
    );
};

// --------------------------------------------------
// Fetch activities from all projects
// --------------------------------------------------

const fetchProjectActivities = async () => {
    activitiesLoading.value = true;
    activitiesError.value = '';

    try {
        const responses = await Promise.all(
            projects.value.map(async (project) => {
                try {
                    const response = await api.get(
                        `/projects/${project.id}/activities`
                    );

                    return (
                        response.data.activities.data || []
                    ).map((activity: ProjectActivity) => ({
                        ...activity,
                        project_name: project.name,
                    }));

                } catch (error) {
                    console.error(
                        `Unable to load activities for ${project.name}`,
                        error
                    );

                    return null;
                }
            })
        );

        activities.value = responses
            .flatMap(response => response || [])
            .sort(
                (a, b) =>
                    new Date(b.created_at).getTime() -
                    new Date(a.created_at).getTime()
            )
            .slice(0, 5);

        if (
            responses.length > 0 &&
            responses.every(response => response === null)
        ) {
            activitiesError.value =
                'Unable to load recent activities.';
        }

    } finally {
        activitiesLoading.value = false;
    }
};

// --------------------------------------------------
// Activity display helpers
// --------------------------------------------------

const getActivityTitle = (event: string): string => {
    const titles: Record<string, string> = {
        task_created: 'Task created',
        task_updated: 'Task updated',
        status_changed: 'Task status changed',
        task_deleted: 'Task deleted',
    };

    return titles[event] || event.replaceAll('_', ' ');
};

const getActivityDetail = (activity: ProjectActivity): string => {
    const details = activity.details || {};

    if (details.title) {
        return details.title;
    }

    if (details.new_values?.title) {
        return details.new_values.title;
    }

    if (details.old_values?.title) {
        return details.old_values.title;
    }

    if (details.new_status) {
        return `${details.old_status} → ${details.new_status}`;
    }

    return activity.project_name;
};

const formatActivityTime = (date: string): string => {
    return new Date(date).toLocaleString();
};

// --------------------------------------------------
// Initial dashboard loading
// --------------------------------------------------

onMounted(() => {
    validateSession();
});
</script>

<template>
    <!-- Session validation -->
    <div
        v-if="isCheckingSession"
        class="flex min-h-screen items-center justify-center bg-slate-50"
    >
        <p class="text-sm font-medium text-slate-600">
            Checking your session...
        </p>
    </div>

    <!-- Login -->
    <Login
        v-else-if="!isAuthenticated"
        @login-success="handleLoginSuccess"
    />

    <!-- Dashboard -->
    <div
        v-else
        class="min-h-screen bg-slate-50 text-slate-800 md:flex"
    >

        <!-- Sidebar -->
        <aside class="w-full bg-slate-900 text-white md:min-h-screen md:w-64 md:shrink-0">

            <div class="border-b border-slate-700 p-4 sm:p-6">
                <h1 class="text-2xl font-bold tracking-wide">
                    Team<span class="text-indigo-400">Flow</span>
                </h1>

                <p class="mt-1 text-xs text-slate-400">
                    Project Management Workspace
                </p>
            </div>

            <nav class="grid grid-cols-2 gap-2 p-3 md:block md:space-y-2 md:p-4">
                <button
                    v-for="item in menuItems"
                    :key="item.name"
                    @click="activeMenu = item.name"
                    class="flex w-full min-w-0 items-center gap-2 rounded-lg px-3 py-3 text-xs text-left transition sm:gap-3 sm:px-4 sm:text-sm md:w-full"
                    :class="activeMenu === item.name
                        ? 'bg-indigo-600 text-white'
                        : 'text-slate-300 hover:bg-slate-800'"
                >
                    <span>{{ item.icon }}</span>
                    {{ item.name }}
                </button>
            </nav>

            <div class="hidden border-t border-slate-700 p-6 md:block">
                <p class="text-xs text-slate-400">WORKSPACE</p>
                <p class="mt-2 text-sm font-medium">My Organization</p>
            </div>

        </aside>

        <!-- Main content -->
        <main class="min-w-0 flex-1 p-4 sm:p-5 md:p-8">

            <!-- Header -->
            <header class="mb-6 flex flex-col gap-4 sm:mb-8 sm:flex-row sm:items-start sm:justify-between">

                <div>
                    <p class="text-sm text-slate-500">
                        Workspace / {{ activeMenu }}
                    </p>

                    <h2 class="mt-1 text-xl font-bold sm:text-2xl">
                        {{ activeMenu }}
                    </h2>

                    <p class="mt-1 text-xs text-slate-500 sm:text-sm">
                        Welcome back! Here's what's happening with your projects.
                    </p>
                </div>

                <div class="flex w-full items-center justify-between gap-3 sm:w-auto sm:justify-end sm:gap-4">
                    <button
                        @click="activeMenu = 'Notifications'"
                        class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs hover:bg-slate-50 sm:px-4 sm:text-sm"
                    >
                        Notifications
                    </button>

                    <div class="flex items-center gap-2 sm:gap-3">
                        <div class="hidden text-right sm:block">
                            <p class="text-sm font-semibold">
                                {{ currentUser?.name || 'User' }}
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ currentUser?.email || '' }}
                            </p>
                        </div>

                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-sm font-semibold text-white sm:h-10 sm:w-10"
                            :title="currentUser?.name || 'User'"
                        >
                            {{ currentUser?.name?.charAt(0).toUpperCase() || 'U' }}
                        </div>

                        <button
                            @click="logout"
                            class="shrink-0 rounded-lg border border-red-200 bg-white px-3 py-2 text-xs font-medium text-red-600 transition hover:bg-red-50 sm:px-4 sm:text-sm"
                        >
                            Logout
                        </button>
                    </div>
                </div>

            </header>
            <!-- Projects Screen -->
            <div v-if="activeMenu === 'Projects'">
    <button
        v-if="selectedProjectId !== null"
        @click="selectedProjectId = null"
        class="mb-4 rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-100"
    >
        ← Back to Projects
    </button>

    <ProjectDetails
        v-if="selectedProjectId !== null"
        :project-id="selectedProjectId"
    />

    <Projects
        v-else
        @select-project="selectedProjectId = $event"
    />

</div>

<!-- Notifications Screen -->
<div v-if="activeMenu === 'Notifications'">
    <Notifications />
</div>

<!-- Statistics -->
<section
    v-if="activeMenu === 'Dashboard'"
    class="mb-6 grid grid-cols-2 gap-3 sm:mb-8 sm:gap-5 xl:grid-cols-4"
>
                <template v-if="projectsLoading || tasksLoading">
                    <article
                        v-for="index in 4"
                        :key="`stat-skeleton-${index}`"
                        class="min-w-0 animate-pulse rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-5"
                        aria-hidden="true"
                    >
                        <div class="h-3 w-2/3 rounded bg-slate-200"></div>
                        <div class="mt-5 h-8 w-1/3 rounded bg-slate-200"></div>
                        <div class="mt-3 h-2 w-4/5 rounded bg-slate-100"></div>
                    </article>
                </template>

                <template v-else>
                    <article
                        v-for="stat in stats"
                        :key="stat.title"
                        class="min-w-0 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-5"
                    >
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-medium text-slate-500 sm:text-sm">
                            {{ stat.title }}
                        </p>

                        <span class="text-xl text-indigo-600">
                            {{ stat.icon }}
                        </span>
                    </div>

                    <h3 class="mt-3 text-2xl font-bold sm:mt-4 sm:text-3xl">
                        {{ stat.value }}
                    </h3>

                    <p class="mt-2 text-[11px] text-slate-500 sm:text-xs">
                        {{ stat.change }}
                    </p>
                    </article>
                </template>

            </section>

            <!-- Projects and activities -->
            <section
    v-if="activeMenu === 'Dashboard'"
    class="grid min-w-0 grid-cols-1 gap-4 sm:gap-6 xl:grid-cols-3"
>

                <!-- Recent Projects -->
                <div class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 xl:col-span-2">

                    <div class="mb-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-lg font-semibold">
                                Recent Projects
                            </h3>

                            <p class="mt-1 text-sm text-slate-500">
                                Your latest project updates
                            </p>
                        </div>

                        <button
                            @click="activeMenu = 'Projects'"
                            class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                        >
                            View all →
                        </button>
                    </div>

                    <div
                        v-if="projectsLoading"
                        class="flex items-center gap-3 py-5 text-sm text-slate-500"
                        role="status"
                        aria-live="polite"
                    >
                        <span class="h-4 w-4 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent"></span>
                        Loading projects...
                    </div>

                    <div
                        v-else-if="projectsError"
                        class="flex flex-col items-start gap-3 rounded-lg border border-red-100 bg-red-50 p-4 sm:flex-row sm:items-center sm:justify-between"
                        role="alert"
                    >
                        <p class="text-sm text-red-700">{{ projectsError }}</p>
                        <button
                            @click="fetchProjects"
                            :disabled="projectsLoading"
                            class="rounded-lg border border-red-200 bg-white px-3 py-2 text-xs font-medium text-red-700 hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            Retry
                        </button>
                    </div>

                    <p
                        v-else-if="projects.length === 0"
                        class="text-sm text-slate-500"
                    >
                        No projects found.
                    </p>

                    <div v-else class="space-y-6">

                        <div
                            v-for="project in projects"
                            :key="project.id"
                        >

                            <div class="mb-2 flex min-w-0 items-center justify-between gap-3">

                                <div>
                                    <p class="break-words font-medium">
                                        {{ project.name }}
                                    </p>

                                    <p class="text-xs text-slate-500">
                                        {{ project.members_count }} members
                                    </p>
                                </div>

                                <span class="rounded-full bg-green-100 px-3 py-1 text-xs text-green-700">
                                    {{ project.status }}
                                </span>

                            </div>

                            <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                                <div
                                    class="h-full rounded-full bg-indigo-600"
                                    :style="{
                                        width: getProjectProgress(project.id) + '%'
                                    }"
                                ></div>
                            </div>

                            <p class="mt-1 text-right text-xs text-slate-500">
                                {{ tasksLoading
                                    ? 'Calculating progress...'
                                    : getProjectProgress(project.id) + '% completed'
                                }}
                            </p>

                            <p class="mt-1 text-xs text-slate-500">
                                {{ project.description || 'No project description available.' }}
                            </p>

                        </div>

                    </div>

                    <div
                        v-if="tasksError"
                        class="mt-4 flex flex-col items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 sm:flex-row sm:items-center sm:justify-between"
                        role="alert"
                    >
                        <p class="text-xs text-amber-800">{{ tasksError }}</p>
                        <button
                            @click="fetchProjectTasks"
                            :disabled="tasksLoading"
                            class="rounded-md border border-amber-300 bg-white px-3 py-1.5 text-xs font-medium text-amber-800 hover:bg-amber-100 disabled:opacity-50"
                        >
                            Retry
                        </button>
                    </div>

                </div>

                <!-- Recent Activity -->
                <div class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">

                    <h3 class="text-lg font-semibold">
                        Recent Activity
                    </h3>

                    <p class="mt-1 text-sm text-slate-500">
                        Latest workspace updates
                    </p>

                    <div
                        v-if="activitiesLoading"
                        class="mt-6 flex items-center gap-3 text-sm text-slate-500"
                        role="status"
                        aria-live="polite"
                    >
                        <span class="h-4 w-4 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent"></span>
                        Loading activities...
                    </div>

                    <div
                        v-else-if="activitiesError"
                        class="mt-6 rounded-lg border border-red-100 bg-red-50 p-4"
                        role="alert"
                    >
                        <p class="text-sm text-red-700">{{ activitiesError }}</p>
                        <button
                            @click="fetchProjectActivities"
                            :disabled="activitiesLoading"
                            class="mt-3 rounded-lg border border-red-200 bg-white px-3 py-2 text-xs font-medium text-red-700 hover:bg-red-100 disabled:opacity-50"
                        >
                            Retry
                        </button>
                    </div>

                    <p
                        v-else-if="activities.length === 0"
                        class="mt-6 text-sm text-slate-500"
                    >
                        No recent activities found.
                    </p>

                    <div
                        v-else
                        class="mt-6 space-y-6"
                    >

                        <div
                            v-for="activity in activities"
                            :key="`${activity.project_id}-${activity.id}`"
                            class="border-l-2 border-indigo-200 pl-4"
                        >

                            <p class="text-sm font-medium">
                                {{ getActivityTitle(activity.event) }}
                            </p>

                            <p class="mt-1 text-sm text-slate-600">
                                {{ getActivityDetail(activity) }}
                            </p>

                            <p class="mt-1 text-xs text-slate-500">
                                {{ activity.project_name }}
                            </p>

                            <p class="mt-2 text-xs text-slate-400">
                                {{ activity.user?.name || 'System' }}
                                ·
                                {{ formatActivityTime(activity.created_at) }}
                            </p>

                        </div>

                    </div>

                </div>

            </section>

            <!-- Footer -->
            <footer
              v-if="activeMenu === 'Dashboard'"
              class="mt-8 text-center text-xs text-slate-400"
            >
            </footer>
        </main>

    </div>
</template>
