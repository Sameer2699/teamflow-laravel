
<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import Login from './Login.vue';
import api from '../services/api';

// --------------------------------------------------
// Authentication
// --------------------------------------------------

const isAuthenticated = ref(
    !!sessionStorage.getItem('teamflow_token')
);

const activeMenu = ref('Dashboard');

const handleLoginSuccess = async () => {
    isAuthenticated.value = true;
    await fetchProjects();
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
    Record<number, { total: number; completed: number }>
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

        if (responses.every(response => response === null)) {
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
    if (isAuthenticated.value) {
        fetchProjects();
    }
});
</script>

<template>
    <!-- Login -->
    <Login
        v-if="!isAuthenticated"
        @login-success="handleLoginSuccess"
    />

    <!-- Dashboard -->
    <div
        v-else
        class="min-h-screen bg-slate-50 text-slate-800 md:flex"
    >

        <!-- Sidebar -->
        <aside class="w-full bg-slate-900 text-white md:min-h-screen md:w-64 md:shrink-0">

            <div class="border-b border-slate-700 p-6">
                <h1 class="text-2xl font-bold tracking-wide">
                    Team<span class="text-indigo-400">Flow</span>
                </h1>

                <p class="mt-1 text-xs text-slate-400">
                    Project Management Workspace
                </p>
            </div>

            <nav class="flex gap-2 overflow-x-auto p-4 md:block md:space-y-2">
                <button
                    v-for="item in menuItems"
                    :key="item.name"
                    @click="activeMenu = item.name"
                    class="flex shrink-0 items-center gap-3 rounded-lg px-4 py-3 text-sm transition md:w-full"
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
        <main class="min-w-0 flex-1 p-5 md:p-8">

            <!-- Header -->
            <header class="mb-8 flex flex-wrap items-center justify-between gap-4">

                <div>
                    <p class="text-sm text-slate-500">
                        Workspace / {{ activeMenu }}
                    </p>

                    <h2 class="mt-1 text-2xl font-bold">
                        {{ activeMenu }}
                    </h2>

                    <p class="mt-1 text-sm text-slate-500">
                        Welcome back! Here's what's happening with your projects.
                    </p>
                </div>

                <div class="flex items-center gap-3">
                    <button class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm">
                        🔔 Notifications
                    </button>

                    <div class="flex h-10 w-10 items-center justify-center rounded-full bg-indigo-600 font-semibold text-white">
                        S
                    </div>
                </div>

            </header>

            <!-- Statistics -->
            <section class="mb-8 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">

                <article
                    v-for="stat in stats"
                    :key="stat.title"
                    class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-medium text-slate-500">
                            {{ stat.title }}
                        </p>

                        <span class="text-xl text-indigo-600">
                            {{ stat.icon }}
                        </span>
                    </div>

                    <h3 class="mt-4 text-3xl font-bold">
                        {{ stat.value }}
                    </h3>

                    <p class="mt-2 text-xs text-slate-500">
                        {{ stat.change }}
                    </p>
                </article>

            </section>

            <!-- Projects and activities -->
            <section class="grid grid-cols-1 gap-6 xl:grid-cols-3">

                <!-- Recent Projects -->
                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm xl:col-span-2">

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

                    <p
                        v-if="projectsLoading"
                        class="text-sm text-slate-500"
                    >
                        Loading projects...
                    </p>

                    <p
                        v-else-if="projectsError"
                        class="text-sm text-red-600"
                    >
                        {{ projectsError }}
                    </p>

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

                            <div class="mb-2 flex items-center justify-between gap-3">

                                <div>
                                    <p class="font-medium">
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

                    <p
                        v-if="tasksError"
                        class="mt-4 text-xs text-amber-600"
                    >
                        {{ tasksError }}
                    </p>

                </div>

                <!-- Recent Activity -->
                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">

                    <h3 class="text-lg font-semibold">
                        Recent Activity
                    </h3>

                    <p class="mt-1 text-sm text-slate-500">
                        Latest workspace updates
                    </p>

                    <div
                        v-if="activitiesLoading"
                        class="mt-6 text-sm text-slate-500"
                    >
                        Loading activities...
                    </div>

                    <p
                        v-else-if="activitiesError"
                        class="mt-6 text-sm text-red-600"
                    >
                        {{ activitiesError }}
                    </p>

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
            <footer class="mt-8 text-center text-xs text-slate-400">
                TeamFlow © 2026. Project Management Workspace.
            </footer>

        </main>

    </div>
</template>
