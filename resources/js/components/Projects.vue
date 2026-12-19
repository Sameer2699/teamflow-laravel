
<script setup lang="ts">
import { ref, onMounted } from 'vue';
import api from '../services/api';

interface Project {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    status: string;
    owner_id: number;
    members_count: number;
}

const projects = ref<Project[]>([]);
const loading = ref(false);
const error = ref('');
const success = ref('');

const showForm = ref(false);
const creating = ref(false);
const projectName = ref('');
const projectDescription = ref('');
const validationErrors = ref<Record<string, string[]>>({});
const emit = defineEmits<{
    selectProject: [projectId: number];
}>();
const fetchProjects = async () => {
    loading.value = true;
    error.value = '';

    try {
        const response = await api.get('/projects');
        projects.value = response.data.data || [];
    } catch (err: any) {
        error.value = err.response?.data?.message || 'Unable to load projects.';
    } finally {
        loading.value = false;
    }
};

const createProject = async () => {
    error.value = '';
    success.value = '';
    validationErrors.value = {};

    if (!projectName.value.trim()) {
        validationErrors.value = {
            name: ['Project name is required.'],
        };
        return;
    }

    creating.value = true;

    try {
        const response = await api.post('/projects', {
            name: projectName.value.trim(),
            description: projectDescription.value.trim() || null,
        });

        success.value = response.data.message || 'Project created successfully.';

        projectName.value = '';
        projectDescription.value = '';
        showForm.value = false;

        await fetchProjects();
    } catch (err: any) {
        if (err.response?.status === 422) {
            validationErrors.value = err.response.data.errors || {};
        } else {
            error.value = err.response?.data?.message || 'Unable to create project.';
        }
    } finally {
        creating.value = false;
    }
};

onMounted(fetchProjects);
</script>

<template>
    <div>
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Projects</h1>
                <p class="mt-2 text-sm text-slate-500">
                    Manage all your projects here.
                </p>
            </div>

            <button
                @click="showForm = !showForm"
                class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
            >
                {{ showForm ? 'Cancel' : '+ New Project' }}
            </button>
        </div>

        <p v-if="success" class="mb-4 rounded-lg bg-green-50 p-3 text-sm text-green-700">
            {{ success }}
        </p>

        <p v-if="error" class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">
            {{ error }}
        </p>

        <!-- Create Project Form -->
        <div v-if="showForm" class="mb-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold text-slate-800">
                Create New Project
            </h2>

            <form @submit.prevent="createProject">
                <div class="mb-4">
                    <label class="mb-2 block text-sm font-medium text-slate-700">
                        Project Name
                    </label>

                    <input
                        v-model="projectName"
                        type="text"
                        maxlength="150"
                        placeholder="Enter project name"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-indigo-500"
                    />

                    <p v-if="validationErrors.name" class="mt-1 text-sm text-red-600">
                        {{ validationErrors.name[0] }}
                    </p>
                </div>

                <div class="mb-4">
                    <label class="mb-2 block text-sm font-medium text-slate-700">
                        Description
                    </label>

                    <textarea
                        v-model="projectDescription"
                        maxlength="2000"
                        rows="3"
                        placeholder="Describe your project"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-indigo-500"
                    ></textarea>

                    <p v-if="validationErrors.description" class="mt-1 text-sm text-red-600">
                        {{ validationErrors.description[0] }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="creating"
                    class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                >
                    {{ creating ? 'Creating...' : 'Create Project' }}
                </button>
            </form>
        </div>

        <p v-if="loading" class="text-slate-500">Loading projects...</p>

        <div v-else-if="projects.length === 0" class="rounded-xl border bg-white p-6 text-slate-500">
            No projects found. Create your first project.
        </div>

        <div v-else class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            <div
                v-for="project in projects"
                :key="project.id"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
            >
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="font-semibold text-slate-800">
                        {{ project.name }}
                    </h3>

                    <span class="rounded-full bg-green-100 px-3 py-1 text-xs text-green-700">
                        {{ project.status }}
                    </span>
                </div>

                <p class="mb-5 text-sm text-slate-500">
                    {{ project.description || 'No description available.' }}
                </p>

                <div class="border-t border-slate-100 pt-3 text-sm text-slate-500">
                    {{ project.members_count ?? 0 }} members
                </div>
                <button
                 @click="$emit('selectProject', project.id)"
                 class="mt-4 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                >
                View Details
                </button>
            </div>
        </div>
    </div>
</template>
